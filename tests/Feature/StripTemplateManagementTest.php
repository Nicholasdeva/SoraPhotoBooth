<?php

namespace Tests\Feature;

use App\Models\PhotoboothSession;
use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use App\Services\StripTemplateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StripTemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_admin_can_upload_and_preview_a_valid_private_png(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Wedding', 'wedding');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => $this->png('wedding.png'),
                'is_active' => '1',
                'is_default' => '1',
            ]))
            ->assertRedirect(route('admin.templates.index'));

        $template = StripTemplate::query()->with('assets')->firstOrFail();
        $asset = $template->assets->first();
        $version = $template->versions()->firstOrFail();

        $this->assertSame('local', $asset->disk);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertSame(400, $asset->width);
        $this->assertSame(1200, $asset->height);
        $this->assertTrue(Storage::disk('local')->exists($asset->path));
        $this->assertSame($asset->id, $version->overlay_asset_id);
        $this->assertSame($asset->path, $version->design_json['overlay']['path']);
        $this->assertSame(
            $this->defaultPhotoSlots(),
            $template->canvas_json['photo_slots'],
        );
        $this->assertSame(
            $this->defaultPhotoSlots(),
            $version->design_json['canvas']['photo_slots'],
        );

        $this->actingAs($admin)
            ->get(route('admin.templates.preview', $template))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_upload_rejects_non_png_invalid_image_small_dimensions_and_files_over_ten_mb(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Birthday', 'birthday');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
            ]))
            ->assertSessionHasErrors('png');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => $this->png('too-small.png', 50, 50),
            ]))
            ->assertSessionHasErrors('png');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => UploadedFile::fake()->create('oversized.png', 10241, 'image/png'),
            ]))
            ->assertSessionHasErrors('png');

        $this->assertSame(0, StripTemplate::query()->count());
        $this->assertSame(0, StripAsset::query()->count());
    }

    public function test_replacing_png_creates_a_new_version_and_keeps_old_asset(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Graduation', 'graduation');
        $template = $this->createTemplate($admin, $category, 'Graduation Strip');
        $firstVersion = $template->versions()->firstOrFail();
        $oldAsset = $firstVersion->overlayAsset;

        $this->actingAs($admin)
            ->put(route('admin.templates.update', $template), $this->templateInput($category, [
                'name' => 'Graduation 2026',
                'description' => 'Updated design',
                'png' => $this->png('replacement.png', 600, 1600),
                'is_active' => '1',
                'is_default' => '0',
            ]))
            ->assertRedirect(route('admin.templates.index'));

        $template->refresh();
        $versions = $template->versions()->reorder('version_number')->get();
        $newAsset = $versions->last()->overlayAsset;

        $this->assertSame('Graduation 2026', $template->name);
        $this->assertCount(2, $versions);
        $this->assertSame($oldAsset->id, $versions->first()->overlay_asset_id);
        $this->assertSame('Graduation Strip', $versions->first()->name_snapshot);
        $this->assertSame('Graduation 2026', $versions->last()->name_snapshot);
        $this->assertNotSame($oldAsset->id, $newAsset->id);
        $this->assertTrue(Storage::disk('local')->exists($oldAsset->path));
        $this->assertTrue(Storage::disk('local')->exists($newAsset->path));
    }

    public function test_png_frame_configuration_is_validated_and_changes_are_versioned(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Frames', 'frames');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => $this->png('unconfirmed.png'),
                'photo_slots_confirmed' => '0',
            ]))
            ->assertSessionHasErrors('photo_slots_confirmed');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => $this->png('outside.png'),
                'photo_slots' => json_encode([[
                    'x' => 0.8,
                    'y' => 0.1,
                    'width' => 0.3,
                    'height' => 0.2,
                ]]),
            ]))
            ->assertSessionHasErrors('photo_slots.0.width');

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), $this->templateInput($category, [
                'png' => $this->png('valid.png'),
            ]))
            ->assertRedirect(route('admin.templates.index'));

        $template = StripTemplate::query()->firstOrFail();
        $previousVersion = $template->versions()->firstOrFail();
        $updatedSlots = [
            ['x' => 0.12, 'y' => 0.08, 'width' => 0.76, 'height' => 0.22],
            ['x' => 0.12, 'y' => 0.36, 'width' => 0.76, 'height' => 0.22],
        ];

        $this->actingAs($admin)
            ->put(route('admin.templates.update', $template), $this->templateInput($category, [
                'name' => $template->name,
                'png' => null,
                'photo_slots' => json_encode($updatedSlots),
                'photo_slots_confirmed' => '1',
            ]))
            ->assertRedirect(route('admin.templates.index'));

        $template->refresh();
        $this->assertSame($updatedSlots, $template->canvas_json['photo_slots']);
        $this->assertCount(2, $template->versions);
        $this->assertNotSame(
            $previousVersion->design_json['canvas']['photo_slots'],
            $template->versions()->firstOrFail()->design_json['canvas']['photo_slots'],
        );

        $this->post(route('admin.templates.versions.restore', [$template, $previousVersion]))
            ->assertRedirect(route('admin.templates.show', $template));
        $this->assertSame($this->defaultPhotoSlots(), $template->fresh()->canvas_json['photo_slots']);
        $this->assertSame(3, $template->versions()->count());
    }

    public function test_frame_detection_endpoint_is_authorized_and_returns_candidates_without_saving(): void
    {
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);
        $png = $this->transparentFramePng('transparent-frames.png');

        $this->postJson(route('admin.templates.detect-frames'), ['png' => $png])
            ->assertUnauthorized();

        $response = $this->actingAs($staff)
            ->postJson(route('staff.templates.detect-frames'), [
                'png' => $this->transparentFramePng('transparent-frames.png'),
            ])
            ->assertOk()
            ->assertJsonPath('detected', true)
            ->assertJsonCount(2, 'slots');

        $this->assertSame(0, StripTemplate::query()->count());
        $this->assertSame(0, StripAsset::query()->count());
        $this->assertGreaterThan(0, $response->json('confidence'));

        $category = $this->createCategory('Existing', 'existing');
        $template = app(StripTemplateManager::class)->create([
            'name' => 'Existing PNG',
            'description' => null,
            'category_id' => $category->id,
            'is_active' => true,
            'is_default' => false,
        ], $this->transparentFramePng('stored-frames.png'), $staff);

        $this->actingAs($staff)
            ->postJson(route('staff.templates.frames.detect', $template))
            ->assertOk()
            ->assertJsonPath('detected', true)
            ->assertJsonCount(2, 'slots');
    }

    public function test_photobooth_uses_the_png_slot_layout_from_the_selected_template_version(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Photobooth', 'photobooth');
        $slots = [
            ['x' => 0.1, 'y' => 0.08, 'width' => 0.8, 'height' => 0.18],
            ['x' => 0.1, 'y' => 0.3, 'width' => 0.8, 'height' => 0.18],
            ['x' => 0.1, 'y' => 0.52, 'width' => 0.8, 'height' => 0.18],
        ];
        $template = app(StripTemplateManager::class)->create([
            'name' => 'Slot Layout',
            'description' => null,
            'category_id' => $category->id,
            'is_active' => true,
            'is_default' => false,
            'photo_slots_confirmed' => true,
            'photo_slots' => $slots,
        ], $this->png('slot-layout.png'), $admin);
        $version = $template->versions()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('photobooth.index'))
            ->assertOk()
            ->assertSee('"photo_slots"', false);

        $sessionId = $this->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $version->id,
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ])->assertCreated()->json('id');

        $changedSlots = [
            ['x' => 0.2, 'y' => 0.08, 'width' => 0.6, 'height' => 0.18],
            ['x' => 0.2, 'y' => 0.3, 'width' => 0.6, 'height' => 0.18],
            ['x' => 0.2, 'y' => 0.52, 'width' => 0.6, 'height' => 0.18],
        ];
        app(StripTemplateManager::class)->update($template, [
            'name' => $template->name,
            'description' => null,
            'category_id' => $category->id,
            'is_active' => true,
            'is_default' => false,
            'photo_slots_confirmed' => true,
            'photo_slots' => $changedSlots,
        ], null, $admin);

        $this->assertSame($slots, $version->fresh()->design_json['canvas']['photo_slots']);
        $this->assertSame(
            $slots,
            PhotoboothSession::query()->findOrFail($sessionId)
                ->templateVersion->design_json['canvas']['photo_slots'],
        );
        $this->assertSame($changedSlots, $template->fresh()->canvas_json['photo_slots']);
    }

    public function test_png_template_can_restore_a_historical_version_without_replacing_its_asset(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Archive', 'archive');
        $template = $this->createTemplate($admin, $category, 'Original PNG');
        $versionOne = $template->versions()->firstOrFail();
        $originalOverlay = $versionOne->overlayAsset;

        $this->actingAs($admin)
            ->put(route('admin.templates.update', $template), $this->templateInput($category, [
                'name' => 'Revised PNG',
                'description' => 'Revised metadata',
                'png' => $this->png('revised.png', 600, 1600),
                'is_active' => '1',
                'is_default' => '0',
            ]))
            ->assertRedirect(route('admin.templates.index'));

        $this->post(route('admin.templates.versions.restore', [
            $template,
            $versionOne,
        ]))->assertRedirect(route('admin.templates.show', $template));

        $template->refresh();
        $latest = $template->versions()->firstOrFail();
        $this->assertSame(3, $latest->version_number);
        $this->assertSame('Original PNG', $template->name);
        $this->assertSame('png', $template->source_type);
        $this->assertSame($versionOne->overlay_asset_id, $latest->overlay_asset_id);
        $this->assertSame($originalOverlay->path, $latest->design_json['overlay']['path']);
        $this->assertCount(3, $template->versions);

        $preview = $this->actingAs($admin)
            ->get(route('admin.templates.preview', $template))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame(
            Storage::disk('local')->get($originalOverlay->path),
            $preview->streamedContent(),
        );

        $this->post(route('admin.templates.duplicate', $template))->assertRedirect();
        $copy = StripTemplate::query()->where('id', '<>', $template->getKey())->firstOrFail();
        $copyVersion = $copy->versions()->firstOrFail();
        $copyOverlay = $copy->assets()->findOrFail($copyVersion->overlay_asset_id);
        $this->assertSame($copyOverlay->path, $copyVersion->design_json['overlay']['path']);
        $this->assertTrue(Storage::disk('local')->exists($copyOverlay->path));
    }

    public function test_only_one_active_template_can_be_default_and_deactivation_clears_default(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Corporate', 'corporate');
        $first = $this->createTemplate($admin, $category, 'Corporate A', true, true);
        $second = $this->createTemplate($admin, $category, 'Corporate B', true, true);

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);

        $this->actingAs($admin)
            ->patch(route('admin.templates.status', $second), ['is_active' => '0'])
            ->assertRedirect();

        $this->assertFalse($second->fresh()->is_default);
        $this->assertSame(0, StripTemplate::query()->where('is_default', true)->count());
    }

    public function test_template_can_be_duplicated_as_an_inactive_independent_copy(): void
    {
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);
        $category = $this->createCategory('Event', 'event');
        $source = $this->createTemplate($staff, $category, 'Event Strip', true, true);
        $sourceAsset = $source->assets()->firstOrFail();

        $this->actingAs($staff)
            ->post(route('staff.templates.duplicate', $source))
            ->assertRedirect();

        $copy = StripTemplate::query()->where('id', '<>', $source->id)->firstOrFail();
        $copyAsset = $copy->assets()->firstOrFail();

        $this->assertSame('Event Strip (salinan)', $copy->name);
        $this->assertFalse($copy->is_active);
        $this->assertFalse($copy->is_default);
        $this->assertNotSame($sourceAsset->path, $copyAsset->path);
        $this->assertTrue(Storage::disk('local')->exists($sourceAsset->path));
        $this->assertTrue(Storage::disk('local')->exists($copyAsset->path));
        $this->assertSame(1, $copy->versions()->count());
    }

    public function test_archiving_template_preserves_assets_versions_and_linked_sessions(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Custom', 'custom');
        $template = $this->createTemplate($admin, $category, 'Custom Strip', true, true);
        $version = $template->versions()->firstOrFail();
        $asset = $version->overlayAsset;
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $version->id,
            'operator_id' => $admin->id,
            'status' => 'completed',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.templates.destroy', $template))
            ->assertRedirect(route('admin.templates.index'));

        $this->assertSoftDeleted('strip_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('strip_template_versions', ['id' => $version->id]);
        $this->assertDatabaseHas('photobooth_sessions', ['id' => $session->id]);
        $this->assertTrue(Storage::disk('local')->exists($asset->path));
        $this->assertSame($template->id, $session->fresh()->templateVersion->template->id);
        $this->assertFalse(StripTemplate::withTrashed()->findOrFail($template->id)->is_default);
    }

    public function test_staff_can_manage_templates_but_cannot_access_admin_routes_and_guests_are_blocked(): void
    {
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);
        $category = $this->createCategory('Wedding', 'wedding');

        $this->get(route('staff.templates.index'))->assertRedirect(route('login'));
        $this->actingAs($staff)
            ->get(route('admin.templates.index'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('staff.templates.store'), $this->templateInput($category, [
                'png' => $this->png('staff-template.png'),
                'is_active' => '1',
                'is_default' => '0',
            ]))
            ->assertRedirect(route('staff.templates.index'));
    }

    public function test_category_crud_generates_unique_slugs_and_prevents_deleting_used_categories(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Birthday Party',
                'description' => 'Kategori ulang tahun',
                'is_active' => '1',
                'sort_order' => 1,
            ])
            ->assertRedirect(route('admin.categories.index'));
        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Birthday Party',
                'description' => '',
                'is_active' => '1',
                'sort_order' => 2,
            ])
            ->assertRedirect(route('admin.categories.index'));

        $categories = StripCategory::query()->orderBy('id')->get();
        $this->assertSame('birthday-party', $categories[0]->slug);
        $this->assertSame('birthday-party-2', $categories[1]->slug);

        $this->actingAs($admin)
            ->put(route('admin.categories.update', $categories[0]), [
                'name' => 'Birthday Event',
                'description' => 'Kategori diperbarui',
                'is_active' => '0',
                'sort_order' => 3,
            ])
            ->assertRedirect(route('admin.categories.index'));
        $this->assertSame('birthday-event', $categories[0]->fresh()->slug);
        $this->assertFalse($categories[0]->fresh()->is_active);

        $template = $this->createTemplate($admin, $categories[1], 'Birthday Template');
        $this->actingAs($admin)
            ->delete(route('admin.categories.destroy', $categories[1]))
            ->assertForbidden();
        $this->assertDatabaseHas('strip_categories', ['id' => $categories[1]->id]);

        $this->actingAs($admin)
            ->delete(route('admin.categories.destroy', $categories[0]))
            ->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('strip_categories', ['id' => $categories[0]->id]);
        $this->assertDatabaseHas('strip_templates', ['id' => $template->id]);
    }

    public function test_template_list_filters_by_search_category_status_and_type(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $wedding = $this->createCategory('Wedding', 'wedding');
        $birthday = $this->createCategory('Birthday', 'birthday');
        $this->createTemplate($admin, $wedding, 'Wedding Classic', true);
        $this->createTemplate($admin, $wedding, 'Wedding Draft', false);
        $this->createTemplate($admin, $birthday, 'Birthday Classic', true);

        $this->actingAs($admin)
            ->get(route('admin.templates.index', [
                'q' => 'Classic',
                'category_id' => $wedding->id,
                'status' => 'active',
                'type' => 'png',
            ]))
            ->assertOk()
            ->assertViewHas('templates', fn ($templates): bool => $templates->total() === 1)
            ->assertSee('Wedding Classic')
            ->assertDontSee('Wedding Draft')
            ->assertDontSee('Birthday Classic');
    }

    public function test_template_library_sorts_by_name_and_updated_date(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Sorted', 'sorted');
        $this->createTemplate($admin, $category, 'Bravo');
        $this->createTemplate($admin, $category, 'Alpha');

        $this->actingAs($admin)
            ->get(route('admin.templates.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertOk()
            ->assertViewHas('templates', fn ($templates): bool => $templates->pluck('name')->all() === ['Alpha', 'Bravo']);

        $this->get(route('admin.templates.index', ['sort' => 'created_at', 'direction' => 'desc']))
            ->assertOk()
            ->assertViewHas('templates', fn ($templates): bool => $templates->pluck('name')->all() === ['Alpha', 'Bravo']);
    }

    public function test_template_and_category_management_forms_render_for_staff(): void
    {
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);
        $category = $this->createCategory('Wedding', 'wedding');
        $template = $this->createTemplate($staff, $category, 'Wedding Strip');

        $this->actingAs($staff)
            ->get(route('staff.templates.create'))
            ->assertOk()
            ->assertViewIs('templates.form')
            ->assertSee('Tambah template PNG');

        $this->get(route('staff.templates.edit', $template))
            ->assertOk()
            ->assertViewIs('templates.form')
            ->assertSee('Wedding Strip');

        $this->get(route('staff.categories.index'))
            ->assertOk()
            ->assertViewIs('categories.index')
            ->assertSee('Wedding')
            ->assertSee('1');

        $this->get(route('staff.categories.create'))
            ->assertOk()
            ->assertViewIs('categories.form');

        $this->get(route('staff.categories.edit', $category))
            ->assertOk()
            ->assertViewIs('categories.form')
            ->assertSee('wedding');
    }

    public function test_category_cannot_be_deleted_after_a_template_is_archived(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Custom', 'custom');
        $template = $this->createTemplate($admin, $category, 'Archived Template');
        $this->actingAs($admin)->delete(route('admin.templates.destroy', $template));

        $this->delete(route('admin.categories.destroy', $category))
            ->assertForbidden();

        $this->assertDatabaseHas('strip_categories', ['id' => $category->id]);
    }

    public function test_template_list_is_paginated(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $category = $this->createCategory('Event', 'event');

        for ($number = 1; $number <= 13; $number++) {
            StripTemplate::query()->create([
                'category_id' => $category->id,
                'name' => 'Event '.$number,
                'source_type' => 'png',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.templates.index'))
            ->assertOk()
            ->assertViewHas('templates', fn ($templates): bool => $templates->total() === 13 && $templates->count() === 12)
            ->assertSee('Berikutnya');

        $this->get(route('admin.templates.index', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('templates', fn ($templates): bool => $templates->total() === 13 && $templates->count() === 1);
    }

    private function createUser(string $name, string $email, string $role): User
    {
        return User::query()->create([
            'name' => $name,
            'username' => str()->slug($name),
            'email' => $email,
            'password' => 'SecurePassword!123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function createCategory(string $name, string $slug): StripCategory
    {
        return StripCategory::query()->create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createTemplate(
        User $actor,
        StripCategory $category,
        string $name,
        bool $active = true,
        bool $default = false,
    ): StripTemplate {
        return app(StripTemplateManager::class)->create([
            'name' => $name,
            'description' => null,
            'category_id' => $category->id,
            'is_active' => $active,
            'is_default' => $default,
        ], $this->png(strtolower(str_replace(' ', '-', $name)).'.png'), $actor);
    }

    private function templateInput(StripCategory $category, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Photostrip',
            'description' => 'Template photostrip',
            'category_id' => $category->id,
            'is_active' => '1',
            'is_default' => '0',
            'photo_slots' => json_encode($this->defaultPhotoSlots()),
            'photo_slots_confirmed' => '1',
        ], $overrides);
    }

    private function defaultPhotoSlots(): array
    {
        return [
            ['x' => 0.1, 'y' => 0.1, 'width' => 0.8, 'height' => 0.2],
            ['x' => 0.1, 'y' => 0.4, 'width' => 0.8, 'height' => 0.2],
        ];
    }

    private function transparentFramePng(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(400, 1200);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        $opaque = imagecolorallocatealpha($image, 255, 255, 255, 0);
        imagefilledrectangle($image, 0, 0, 399, 1199, $transparent);

        foreach ([80, 600] as $top) {
            imagefilledrectangle($image, 35, $top, 364, $top + 420, $opaque);
            imagefilledrectangle($image, 50, $top + 15, 349, $top + 405, $transparent);
        }

        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function png(string $name, int $width = 400, int $height = 1200): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height)->size(128);
    }
}
