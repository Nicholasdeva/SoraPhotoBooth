<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Models\PhotoboothSession;
use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use App\Services\TemplateVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoboothTest extends TestCase
{
    use RefreshDatabase;

    public function test_photobooth_lists_only_active_templates_and_reports_missing_sony_bridge(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $active = $this->createTemplate('Active wedding strip');
        $this->createTemplate('Inactive birthday strip', false);

        $this->actingAs($staff)
            ->get(route('photobooth.index'))
            ->assertOk()
            ->assertSee('Active wedding strip')
            ->assertDontSee('Inactive birthday strip')
            ->assertSee('Camera Bridge Sony belum tersedia')
            ->assertSee('Koneksi Sony USB')
            ->assertSee('Impor foto asli dari kartu atau Sony Remote Camera Control')
            ->assertSee('Tidak ada foto simulasi');
    }

    public function test_session_is_bound_to_the_selected_template_version_and_valid_capture_settings(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Classic Strip');
        $version = $template->versions()->firstOrFail();

        $this->actingAs($staff)
            ->postJson(route('photobooth.sessions.store'), [
                'template_version_id' => $version->id,
                'photo_count' => 6,
                'countdown_seconds' => 5,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'capturing')
            ->assertJsonPath('photo_count', 6)
            ->assertJsonPath('countdown_seconds', 5);

        $session = PhotoboothSession::query()->firstOrFail();
        $this->assertSame($version->id, $session->template_version_id);
        $this->assertSame($staff->id, $session->operator_id);
        $this->assertFalse($session->templateVersion->isDirty());
        $this->assertSame(false, $session->metadata_json['sony_camera_bridge']['remote_shutter']);

        $this->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $version->id,
            'photo_count' => 2,
            'countdown_seconds' => 4,
        ])->assertUnprocessable();
    }

    public function test_photos_can_be_retaken_and_composition_saved_and_downloaded(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Classic Strip');

        $response = $this->actingAs($staff)->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ])->assertCreated();
        $session = PhotoboothSession::query()->findOrFail($response->json('id'));

        foreach ([1, 2, 3] as $position) {
            $this->postJson(route('photobooth.sessions.photos.store', $session), [
                'position' => $position,
                'photo' => UploadedFile::fake()->image('capture.jpg', 320, 240),
            ])->assertOk();
        }

        $photo = Photo::query()->where('session_id', $session->id)->where('position', 2)->firstOrFail();
        $oldPhotoPath = $photo->original_path;
        $originalContents = Storage::disk('local')->get($oldPhotoPath);

        $this->postJson(route('photobooth.sessions.photos.edit', [$session, $photo]), [
            'edited_image' => UploadedFile::fake()->image('edited.jpg', 320, 240),
            'editing' => json_encode($this->editingConfig(), JSON_THROW_ON_ERROR),
        ])->assertOk()
            ->assertJsonPath('id', $photo->id);

        $photo->refresh();
        $oldRenderedPath = $photo->rendered_path;
        $this->assertNotNull($oldRenderedPath);
        $this->assertNotSame($oldPhotoPath, $oldRenderedPath);
        $this->assertSame($originalContents, Storage::disk('local')->get($oldPhotoPath));
        $this->assertSame('warm', $photo->metadata_json['editing']['filter']);
        Storage::disk('local')->assertExists($oldRenderedPath);
        $this->get(route('photobooth.photos.rendered', $photo))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');

        $this->postJson(route('photobooth.sessions.photos.store', $session), [
            'position' => 2,
            'photo' => UploadedFile::fake()->image('retake.jpg', 320, 240),
        ])->assertOk();

        $photo->refresh();
        $this->assertNotSame($oldPhotoPath, $photo->original_path);
        Storage::disk('local')->assertMissing($oldPhotoPath);
        Storage::disk('local')->assertMissing($oldRenderedPath);
        Storage::disk('local')->assertExists($photo->original_path);
        $this->assertNull($photo->rendered_path);
        $this->assertSame('browser-media-preview', $photo->metadata_json['source']);

        $this->postJson(route('photobooth.sessions.complete', $session), [
            'composition' => UploadedFile::fake()->image('composition.png', 600, 1800),
            'metadata' => [
                'width' => 600,
                'height' => 1800,
                'layout' => 'vertical-even-slots',
                'source' => 'html-canvas',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'completed');

        $session->refresh();
        $this->assertSame('completed', $session->status);
        $this->assertSame('local', $session->composition_disk);
        $this->assertNotNull($session->composition_path);
        $this->assertSame(3, $session->photos()->count());
        Storage::disk('local')->assertExists($session->composition_path);

        $this->get(route('photobooth.sessions.download', $session))
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('content-disposition', 'attachment; filename=classic-strip-'.$session->id.'.png');

        $this->get(route('photobooth.sessions.preview', $session))->assertOk();
    }

    public function test_manual_original_import_preserves_jpeg_and_optional_arw_sidecar(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Sony import strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $staff->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $jpeg = UploadedFile::fake()->image('sony-original.jpg', 320, 240);
        $jpegBytes = file_get_contents($jpeg->getRealPath());
        $arw = UploadedFile::fake()->createWithContent('sony-original.arw', 'unmodified-raw-payload');

        $response = $this->actingAs($staff)
            ->postJson(route('photobooth.sessions.photos.import', $session), [
                'position' => 1,
                'photo' => $jpeg,
                'raw_file' => $arw,
            ])
            ->assertOk()
            ->assertJsonPath('position', 1)
            ->assertJsonPath('status', 'captured')
            ->assertJsonPath('raw_url', route('photobooth.photos.raw', 1));

        $photo = Photo::query()->where('session_id', $session->id)->firstOrFail();
        $this->assertSame($jpegBytes, Storage::disk('local')->get($photo->original_path));
        $this->assertSame('manual-file-import', $photo->metadata_json['import']['method']);
        $this->assertSame(hash('sha256', $jpegBytes), $photo->metadata_json['import']['sha256']);
        $this->assertSame([], $photo->metadata_json['import']['camera_exif']);

        $this->postJson(route('photobooth.sessions.photos.edit', [$session, $photo]), [
            'edited_image' => UploadedFile::fake()->image('edited.jpg', 320, 240),
            'editing' => json_encode($this->editingConfig(), JSON_THROW_ON_ERROR),
        ])->assertOk();
        $photo->refresh();
        $this->assertSame($jpegBytes, Storage::disk('local')->get($photo->original_path));

        $rawPath = $photo->metadata_json['import']['raw_file']['path'];
        $this->assertSame('unmodified-raw-payload', Storage::disk('local')->get($rawPath));
        $this->assertSame(hash('sha256', 'unmodified-raw-payload'), $photo->metadata_json['import']['raw_file']['sha256']);
        Storage::disk('local')->assertExists($rawPath);
        $this->get($response->json('raw_url'))->assertOk()
            ->assertHeader('content-type', 'application/octet-stream');

        $this->postJson(route('photobooth.sessions.photos.store', $session), [
            'position' => 1,
            'photo' => UploadedFile::fake()->image('retake.jpg', 320, 240),
        ])->assertOk();
        Storage::disk('local')->assertMissing($rawPath);
        $this->assertSame('browser-media-preview', $photo->fresh()->metadata_json['source']);
    }

    public function test_manual_import_rejects_duplicate_jpeg_and_non_arw_sidecar(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Duplicate import strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $staff->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $jpeg = UploadedFile::fake()->image('sony-original.jpg', 320, 240);
        $jpegBytes = file_get_contents($jpeg->getRealPath());

        $this->actingAs($staff)
            ->postJson(route('photobooth.sessions.photos.import', $session), [
                'position' => 1,
                'photo' => UploadedFile::fake()->createWithContent('invalid.jpg', 'not a JPEG'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->postJson(route('photobooth.sessions.photos.import', $session), [
            'position' => 1,
            'photo' => $jpeg,
        ])
            ->assertOk();

        $this->postJson(route('photobooth.sessions.photos.import', $session), [
            'position' => 2,
            'photo' => UploadedFile::fake()->createWithContent('copy.jpg', $jpegBytes),
            'raw_file' => UploadedFile::fake()->createWithContent('not-raw.bin', 'raw'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('raw_file');

        $this->postJson(route('photobooth.sessions.photos.import', $session), [
            'position' => 2,
            'photo' => UploadedFile::fake()->createWithContent('copy.jpg', $jpegBytes),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertSame(1, $session->photos()->count());
    }

    public function test_manual_import_and_raw_download_require_session_authorization(): void
    {
        Storage::fake('local');
        $owner = $this->createStaff('Sony Import Owner');
        $otherStaff = $this->createStaff('Sony Import Other');
        $template = $this->createTemplate('Private Sony import');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $owner->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $jpeg = UploadedFile::fake()->image('sony-original.jpg', 320, 240);
        $arw = UploadedFile::fake()->createWithContent('sony-original.arw', 'private-raw-payload');

        $this->actingAs($owner)
            ->postJson(route('photobooth.sessions.photos.import', $session), [
                'position' => 1,
                'photo' => $jpeg,
                'raw_file' => $arw,
            ])
            ->assertOk();
        $photo = Photo::query()->where('session_id', $session->id)->firstOrFail();

        $this->actingAs($otherStaff)
            ->postJson(route('photobooth.sessions.photos.import', $session), [
                'position' => 2,
                'photo' => UploadedFile::fake()->image('unauthorized.jpg', 320, 240),
            ])
            ->assertForbidden();
        $this->get(route('photobooth.photos.raw', $photo))->assertForbidden();
        $this->assertSame(1, $session->photos()->count());
    }

    public function test_photo_edit_is_non_destructive_and_can_be_reverted(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Edited photo strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $staff->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $originalPath = 'photobooth/'.$session->id.'/photos/original.jpg';
        Storage::disk('local')->put($originalPath, UploadedFile::fake()->image('original.jpg', 320, 240)->getContent());
        $photo = $session->photos()->create([
            'position' => 1,
            'status' => 'captured',
            'original_disk' => 'local',
            'original_path' => $originalPath,
            'metadata_json' => ['mime_type' => 'image/jpeg', 'source' => 'browser-media-preview'],
        ]);
        $originalContents = Storage::disk('local')->get($originalPath);

        $this->actingAs($staff)
            ->postJson(route('photobooth.sessions.photos.edit', [$session, $photo]), [
                'edited_image' => UploadedFile::fake()->image('edited.jpg', 320, 240),
                'editing' => json_encode($this->editingConfig(), JSON_THROW_ON_ERROR),
            ])
            ->assertOk()
            ->assertJsonPath('editing.filter', 'warm');

        $photo->refresh();
        $renderedPath = $photo->rendered_path;
        $this->assertNotNull($renderedPath);
        $this->assertSame($originalContents, Storage::disk('local')->get($originalPath));
        $this->assertSame('image/jpeg', $photo->metadata_json['edited_image']['mime_type']);
        Storage::disk('local')->assertExists($renderedPath);

        $this->deleteJson(route('photobooth.sessions.photos.revert', [$session, $photo]))
            ->assertOk()
            ->assertJsonPath('rendered_url', null);

        $photo->refresh();
        $this->assertNull($photo->rendered_path);
        $this->assertArrayNotHasKey('editing', $photo->metadata_json);
        Storage::disk('local')->assertMissing($renderedPath);
        Storage::disk('local')->assertExists($originalPath);
    }

    public function test_photo_edit_validates_configuration_and_session_ownership(): void
    {
        Storage::fake('local');
        $owner = $this->createStaff('Edit Owner');
        $otherStaff = $this->createStaff('Edit Other');
        $template = $this->createTemplate('Edit access strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $owner->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $originalPath = 'photobooth/'.$session->id.'/photos/private.jpg';
        Storage::disk('local')->put($originalPath, UploadedFile::fake()->image('private.jpg', 320, 240)->getContent());
        $photo = $session->photos()->create([
            'position' => 1,
            'status' => 'captured',
            'original_disk' => 'local',
            'original_path' => $originalPath,
            'metadata_json' => ['mime_type' => 'image/jpeg'],
        ]);
        $payload = [
            'edited_image' => UploadedFile::fake()->image('edited.jpg', 320, 240),
            'editing' => json_encode($this->editingConfig(), JSON_THROW_ON_ERROR),
        ];

        $this->actingAs($otherStaff)
            ->postJson(route('photobooth.sessions.photos.edit', [$session, $photo]), $payload)
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson(route('photobooth.sessions.photos.edit', [$session, $photo]), [
                'edited_image' => UploadedFile::fake()->image('edited.jpg', 320, 240),
                'editing' => json_encode(array_merge($this->editingConfig(), ['zoom' => 4]), JSON_THROW_ON_ERROR),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('editing.zoom');

        $this->assertNull($photo->fresh()->rendered_path);
    }

    public function test_staff_cannot_read_another_operators_session_photos_or_composition(): void
    {
        Storage::fake('local');
        $owner = $this->createStaff('Owner');
        $otherStaff = $this->createStaff('Other');
        $template = $this->createTemplate('Private strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $owner->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $photo = $session->photos()->create([
            'position' => 1,
            'status' => 'captured',
            'original_disk' => 'local',
            'original_path' => 'photobooth/private/photo.jpg',
            'rendered_disk' => 'local',
            'rendered_path' => 'photobooth/private/photo-edited.png',
            'metadata_json' => ['mime_type' => 'image/jpeg', 'edited_image' => ['mime_type' => 'image/png']],
        ]);
        Storage::disk('local')->put('photobooth/private/photo.jpg', 'photo');
        Storage::disk('local')->put('photobooth/private/photo-edited.png', 'edited photo');
        Storage::disk('local')->put('photobooth/private/composition.png', 'private composition');
        $session->update([
            'status' => 'completed',
            'composition_disk' => 'local',
            'composition_path' => 'photobooth/private/composition.png',
        ]);

        $this->actingAs($otherStaff)
            ->get(route('photobooth.sessions.show', $session))
            ->assertForbidden();

        $this->get(route('photobooth.photos.show', $photo))->assertForbidden();
        $this->get(route('photobooth.photos.rendered', $photo))->assertForbidden();
        $this->get(route('photobooth.sessions.preview', $session))->assertForbidden();
        $this->get(route('photobooth.sessions.download', $session))->assertForbidden();
    }

    private function createStaff(string $name = 'Studio Staff'): User
    {
        return User::query()->create([
            'name' => $name,
            'username' => str()->slug($name),
            'email' => strtolower(str_replace(' ', '-', $name)).'@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
    }

    private function editingConfig(): array
    {
        return [
            'version' => 1,
            'filter' => 'warm',
            'brightness' => 5,
            'contrast' => 0,
            'saturation' => 0,
            'exposure' => 0,
            'temperature' => 10,
            'sharpness' => 0,
            'zoom' => 1,
            'offset_x' => 0,
            'offset_y' => 0,
            'rotation' => 0,
            'flip_horizontal' => false,
        ];
    }

    private function createTemplate(string $name, bool $active = true): StripTemplate
    {
        $category = StripCategory::query()->create([
            'name' => $name.' category',
            'slug' => str()->slug($name.'-category'),
            'is_active' => true,
        ]);
        $template = StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'source_type' => 'png',
            'is_active' => $active,
        ]);
        $path = 'templates/'.$template->id.'/overlay.png';
        Storage::disk('local')->put($path, 'template overlay');
        StripAsset::query()->create([
            'template_id' => $template->id,
            'asset_type' => 'overlay',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/png',
            'size_bytes' => 16,
            'width' => 600,
            'height' => 1800,
        ]);

        app(TemplateVersionService::class)->create($template);

        return $template->fresh(['versions']);
    }
}
