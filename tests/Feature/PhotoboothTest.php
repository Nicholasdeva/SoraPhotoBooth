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
            ->assertSee('tidak ada foto simulasi');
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

        $this->postJson(route('photobooth.sessions.photos.store', $session), [
            'position' => 2,
            'photo' => UploadedFile::fake()->image('retake.jpg', 320, 240),
        ])->assertOk();

        $photo->refresh();
        $this->assertNotSame($oldPhotoPath, $photo->original_path);
        Storage::disk('local')->assertMissing($oldPhotoPath);
        Storage::disk('local')->assertExists($photo->original_path);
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

    public function test_staff_cannot_read_another_operators_session_or_original_photo(): void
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
        ]);
        Storage::disk('local')->put('photobooth/private/photo.jpg', 'photo');

        $this->actingAs($otherStaff)
            ->get(route('photobooth.sessions.show', $session))
            ->assertForbidden();

        $this->get(route('photobooth.photos.show', $photo))->assertForbidden();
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
