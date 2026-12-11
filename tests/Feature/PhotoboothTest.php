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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoboothTest extends TestCase
{
    use RefreshDatabase;

    public function test_photobooth_lists_active_templates_without_manual_upload_or_sony_warning(): void
    {
        Storage::fake('local');
        $this->assertFalse(Route::has('midtrans.webhook'));
        $this->assertFalse(Route::has('photobooth.sessions.payment.create'));
        $this->assertFalse(Route::has('photobooth.sessions.photos.import'));
        $staff = $this->createStaff();
        $active = $this->createTemplate('Active wedding strip');
        $this->createTemplate('Inactive birthday strip', false);

        $this->actingAs($staff)
            ->get(route('photobooth.index'))
            ->assertOk()
            ->assertSee('Active wedding strip')
            ->assertDontSee('Inactive birthday strip')
            ->assertDontSee('Camera Bridge Sony belum tersedia')
            ->assertDontSee('data-import-photo')
            ->assertDontSee('type="file"');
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
                'mirror_enabled' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'capturing')
            ->assertJsonPath('photo_count', 6)
            ->assertJsonPath('countdown_seconds', 5);

        $session = PhotoboothSession::query()->firstOrFail();
        $this->assertSame($version->id, $session->template_version_id);
        $this->assertSame($staff->id, $session->operator_id);
        $this->assertFalse($session->templateVersion->isDirty());
        $this->assertTrue($session->metadata_json['mirror_enabled']);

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
            'mirror_enabled' => true,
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
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('result_url', route('photobooth.sessions.show', $session));

        $session->refresh();
        $this->assertSame('completed', $session->status);
        $this->assertTrue($session->metadata_json['mirror_enabled']);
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

    public function test_camera_capture_keeps_original_bytes_and_records_mirror_per_photo(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Mirror capture strip');
        $session = $this->actingAs($staff)->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'photo_count' => 3,
            'countdown_seconds' => 3,
            'mirror_enabled' => false,
        ])->assertCreated();
        $session = PhotoboothSession::query()->findOrFail($session->json('id'));

        foreach ([1 => true, 2 => false] as $position => $mirrorEnabled) {
            $capture = UploadedFile::fake()->image('capture-'.$position.'.jpg', 320, 240);
            $originalBytes = file_get_contents($capture->getRealPath());

            $this->postJson(route('photobooth.sessions.photos.store', $session), [
                'position' => $position,
                'mirror_enabled' => (int) $mirrorEnabled,
                'photo' => $capture,
            ])->assertOk()
                ->assertJsonPath('mirror_enabled', $mirrorEnabled);

            $photo = Photo::query()
                ->where('session_id', $session->id)
                ->where('position', $position)
                ->firstOrFail();
            $this->assertSame($mirrorEnabled, $photo->metadata_json['mirror_enabled']);
            $this->assertSame($originalBytes, Storage::disk('local')->get($photo->original_path));
        }
    }

    public function test_session_qr_download_is_public_persistent_and_limited_to_its_token(): void
    {
        Storage::fake('local');
        config(['app.url' => 'https://sora.home.arpa']);
        $staff = $this->createStaff();
        $template = $this->createTemplate('QR session strip');
        $sessions = [];

        foreach ([1, 2] as $index) {
            $session = PhotoboothSession::query()->create([
                'template_version_id' => $template->versions()->firstOrFail()->id,
                'operator_id' => $staff->id,
                'status' => 'completed',
                'photo_count' => 1,
                'countdown_seconds' => 3,
                'composition_disk' => 'local',
                'composition_path' => 'photobooth/'.$index.'/composition/strip.png',
                'completed_at' => now(),
            ]);
            Storage::disk('local')->put($session->composition_path, 'strip-'.$index);
            $photoPath = 'photobooth/'.$index.'/photos/photo.jpg';
            Storage::disk('local')->put($photoPath, 'photo-'.$index);
            $photo = $session->photos()->create([
                'position' => 1,
                'status' => 'captured',
                'original_disk' => 'local',
                'original_path' => $photoPath,
                'metadata_json' => ['mime_type' => 'image/jpeg'],
            ]);
            $sessions[] = [$session, $photo];
        }

        [$firstSession, $firstPhoto] = $sessions[0];
        $this->actingAs($staff)
            ->get(route('photobooth.sessions.show', $firstSession))
            ->assertOk()
            ->assertSee('QR Code unduhan sesi')
            ->assertSee('https://sora.home.arpa/shared/sessions/'.$firstSession->id);

        $firstToken = $firstSession->fresh()->metadata_json['public_download_token'];
        $this->assertMatchesRegularExpression('/\A[a-zA-Z0-9]{64}\z/', $firstToken);
        $shareUrl = 'https://sora.home.arpa'.route('shared.sessions.show', [
            'photoboothSession' => $firstSession,
            'token' => $firstToken,
        ], false);
        $this->assertStringNotContainsString('localhost', $shareUrl);
        $this->assertStringNotContainsString('127.0.0.1', $shareUrl);

        auth()->logout();
        $this->get($shareUrl)->assertOk()
            ->assertSee('Unduh semua foto dan photostrip (ZIP)')
            ->assertSee('Foto 1');
        $this->get(route('shared.sessions.photos.show', [
            'photoboothSession' => $firstSession,
            'token' => $firstToken,
            'photo' => $firstPhoto,
            'download' => 1,
        ]))->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=photo-01.jpg');

        [$secondSession, $secondPhoto] = $sessions[1];
        $this->get(route('shared.sessions.photos.show', [
            'photoboothSession' => $firstSession,
            'token' => $firstToken,
            'photo' => $secondPhoto,
        ]))->assertNotFound();
        $this->get(route('shared.sessions.show', [
            'photoboothSession' => $firstSession,
            'token' => str_repeat('x', 64),
        ]))->assertNotFound();

        $this->actingAs($staff)->get(route('photobooth.sessions.show', $secondSession))->assertOk();
        $secondToken = $secondSession->fresh()->metadata_json['public_download_token'];
        $this->assertNotSame($firstToken, $secondToken);

        auth()->logout();
        $archiveResponse = $this->get(route('shared.sessions.archive', [
            'photoboothSession' => $firstSession,
            'token' => $firstToken,
        ]))->assertOk()
            ->assertHeader('content-type', 'application/zip');
        $archivePath = tempnam(sys_get_temp_dir(), 'sora-test-zip-');
        $this->assertNotFalse($archivePath);

        try {
            file_put_contents($archivePath, $archiveResponse->streamedContent());
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($archivePath) === true);
            $this->assertNotFalse($archive->locateName('photos/photo-01.jpg'));
            $this->assertNotFalse($archive->locateName('photostrip.png'));
            $archive->close();
        } finally {
            if (is_file($archivePath) && ! unlink($archivePath)) {
                throw new \RuntimeException('The test ZIP archive could not be removed.');
            }
        }
    }

    public function test_admin_can_delete_completed_session_files_and_rows_without_touching_another_session(): void
    {
        Storage::fake('local');
        $admin = $this->createAdmin();
        $operator = $this->createStaff();
        $template = $this->createTemplate('Deletion test strip');
        $overlayPath = $template->versions()->firstOrFail()->design_json['overlay']['path'];
        $session = $this->createCompletedSessionWithFiles($operator, $template, 'owned-session');
        $otherSession = $this->createCompletedSessionWithFiles($operator, $template, 'other-session');

        Storage::disk('local')->put('photobooth/'.$session->id.'/support/session.zip', 'session archive');
        Storage::disk('local')->put('photobooth/'.$otherSession->id.'/support/session.zip', 'other archive');

        $this->actingAs($admin)
            ->delete(route('admin.sessions.destroy', $session))
            ->assertRedirect(route('admin.sessions.index'))
            ->assertSessionHas('status', 'Sesi photobooth berhasil dihapus.');

        $this->assertDatabaseMissing('photobooth_sessions', ['id' => $session->id]);
        $this->assertDatabaseMissing('photos', ['session_id' => $session->id]);
        $this->assertDatabaseHas('photobooth_sessions', ['id' => $otherSession->id]);
        $this->assertDatabaseHas('photos', ['session_id' => $otherSession->id]);
        Storage::disk('local')->assertMissing('photobooth/'.$session->id.'/photos/original.jpg');
        Storage::disk('local')->assertMissing('photobooth/'.$session->id.'/photos/edited.png');
        Storage::disk('local')->assertMissing('photobooth/'.$session->id.'/photos/source.arw');
        Storage::disk('local')->assertMissing('photobooth/'.$session->id.'/composition/strip.png');
        Storage::disk('local')->assertMissing('photobooth/'.$session->id.'/support/session.zip');
        Storage::disk('local')->assertExists('photobooth/'.$otherSession->id.'/photos/original.jpg');
        Storage::disk('local')->assertExists('photobooth/'.$otherSession->id.'/photos/edited.png');
        Storage::disk('local')->assertExists('photobooth/'.$otherSession->id.'/composition/strip.png');
        Storage::disk('local')->assertExists('photobooth/'.$otherSession->id.'/support/session.zip');
        Storage::disk('local')->assertExists($overlayPath);

        $this->get(route('admin.sessions.index'))
            ->assertOk()
            ->assertDontSee('Sesi #'.$session->id)
            ->assertSee('Sesi #'.$otherSession->id);
    }

    public function test_admin_cannot_delete_a_session_that_is_still_active(): void
    {
        Storage::fake('local');
        $admin = $this->createAdmin();
        $operator = $this->createStaff();
        $template = $this->createTemplate('Active session strip');
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $operator->id,
            'status' => 'capturing',
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ]);
        $photoPath = 'photobooth/'.$session->id.'/photos/original.jpg';
        Storage::disk('local')->put($photoPath, 'active photo');
        $session->photos()->create([
            'position' => 1,
            'status' => 'captured',
            'original_disk' => 'local',
            'original_path' => $photoPath,
            'metadata_json' => ['mime_type' => 'image/jpeg'],
        ]);

        $this->actingAs($admin)
            ->from(route('admin.sessions.index'))
            ->delete(route('admin.sessions.destroy', $session))
            ->assertRedirect(route('admin.sessions.index'))
            ->assertSessionHasErrors('session');

        $this->assertDatabaseHas('photobooth_sessions', ['id' => $session->id, 'status' => 'capturing']);
        $this->assertDatabaseHas('photos', ['session_id' => $session->id]);
        Storage::disk('local')->assertExists($photoPath);
    }

    public function test_staff_cannot_delete_sessions_and_does_not_see_delete_controls(): void
    {
        Storage::fake('local');
        $staff = $this->createStaff();
        $template = $this->createTemplate('Staff session strip');
        $session = $this->createCompletedSessionWithFiles($staff, $template, 'staff-session');

        $this->actingAs($staff)
            ->get(route('staff.sessions.index'))
            ->assertOk()
            ->assertDontSee('Hapus');

        $this->delete(route('admin.sessions.destroy', $session))->assertForbidden();
        $this->assertDatabaseHas('photobooth_sessions', ['id' => $session->id]);
        $this->assertDatabaseHas('photos', ['session_id' => $session->id]);
        Storage::disk('local')->assertExists('photobooth/'.$session->id.'/photos/original.jpg');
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

    private function createAdmin(): User
    {
        return User::query()->create([
            'name' => 'Studio Admin',
            'username' => 'studio-admin',
            'email' => 'studio-admin@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createCompletedSessionWithFiles(User $operator, StripTemplate $template, string $label): PhotoboothSession
    {
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $template->versions()->firstOrFail()->id,
            'operator_id' => $operator->id,
            'status' => 'completed',
            'photo_count' => 1,
            'countdown_seconds' => 3,
            'composition_disk' => 'local',
            'completed_at' => now(),
        ]);
        $root = 'photobooth/'.$session->id;
        $originalPath = $root.'/photos/original.jpg';
        $renderedPath = $root.'/photos/edited.png';
        $compositionPath = $root.'/composition/strip.png';
        $session->update(['composition_path' => $compositionPath]);
        Storage::disk('local')->put($originalPath, 'original photo');
        Storage::disk('local')->put($renderedPath, 'edited photo');
        Storage::disk('local')->put($compositionPath, 'composition');
        $session->photos()->create([
            'position' => 1,
            'status' => 'captured',
            'original_disk' => 'local',
            'original_path' => $originalPath,
            'rendered_disk' => 'local',
            'rendered_path' => $renderedPath,
            'metadata_json' => [
                'mime_type' => 'image/jpeg',
                'import' => ['raw_file' => ['disk' => 'local', 'path' => $root.'/photos/source.arw']],
            ],
        ]);
        Storage::disk('local')->put($root.'/photos/source.arw', 'raw source');

        return $session;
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
