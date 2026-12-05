<?php

namespace Tests\Feature;

use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StripDesignerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_staff_can_create_and_reopen_a_designer_template_with_local_assets_and_version_history(): void
    {
        $staff = $this->createUser(User::ROLE_STAFF);
        $category = $this->createCategory();
        $design = $this->design($category, [
            'canvas' => [
                'width' => 600,
                'height' => 1800,
                'resolution' => 300,
                'background_color' => '#ffffff',
                'background_image_asset_id' => null,
                'background_image_token' => 'background-token',
            ],
            'elements' => [
                $this->element('photo_slot', 'Photo 1'),
                $this->element('image', 'Brand logo', [
                    'asset_id' => null,
                    'asset_token' => 'logo-token',
                ]),
            ],
        ]);

        $response = $this->actingAs($staff)->post(route('staff.templates.designer.store'), [
            'design' => json_encode($design, JSON_THROW_ON_ERROR),
            'overlay' => $this->png('overlay.png', 600, 1800),
            'assets' => [
                'background-token' => $this->png('background.png', 600, 1800),
                'logo-token' => $this->png('logo.png', 180, 180),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('version', 1)
            ->assertJsonStructure(['id', 'version', 'edit_url', 'library_url']);

        $template = StripTemplate::query()->with(['assets', 'elements', 'versions'])->firstOrFail();
        $background = $template->assets->firstWhere('asset_type', 'decoration');
        $logo = $template->assets->firstWhere('id', $template->elements->firstWhere('element_type', 'image')->asset_id);
        $overlay = $template->versions->first()->overlayAsset;

        $this->assertSame('designer', $template->source_type);
        $this->assertSame($background->id, $template->canvas_json['background_image_asset_id']);
        $this->assertNull($template->canvas_json['background_image_token'] ?? null);
        $this->assertSame(2, $template->elements->count());
        $this->assertSame($logo->id, $template->elements->firstWhere('element_type', 'image')->asset_id);
        $this->assertSame(600, $overlay->width);
        $this->assertSame(1800, $overlay->height);
        $this->assertSame('templates/'.$template->id, dirname($overlay->path));
        $this->assertTrue(Storage::disk('local')->exists($background->path));
        $this->assertTrue(Storage::disk('local')->exists($logo->path));
        $this->assertTrue(Storage::disk('local')->exists($overlay->path));
        $this->assertSame($background->path, $template->versions->first()->design_json['canvas']['background_image']['path']);

        $this->actingAs($staff)
            ->get(route('staff.templates.designer.edit', $template))
            ->assertOk()
            ->assertViewIs('templates.designer')
            ->assertSee('Brand logo');
        $this->actingAs($staff)
            ->get(route('staff.templates.designer.assets.show', [$template, $logo]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->actingAs($staff)
            ->get(route('photobooth.index'))
            ->assertOk()
            ->assertSee('Sora Strip');
        $this->actingAs($staff)
            ->get(route('photobooth.templates.overlay', $template->versions->first()))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $updatedDesign = $this->design($category, [
            'name' => 'Sora Strip Updated',
            'canvas' => [
                'width' => 600,
                'height' => 1800,
                'resolution' => 300,
                'background_color' => '#f8f6f1',
                'background_image_asset_id' => $background->id,
                'background_image_token' => null,
            ],
            'elements' => [
                $this->element('photo_slot', 'Photo 1'),
                $this->element('image', 'Brand logo', [
                    'asset_id' => $logo->id,
                    'asset_token' => null,
                ]),
            ],
        ]);

        $this->post(route('staff.templates.designer.update', $template), [
            'design' => json_encode($updatedDesign, JSON_THROW_ON_ERROR),
            'overlay' => $this->png('overlay-v2.png', 600, 1800),
        ])->assertOk()->assertJsonPath('version', 2);

        $template->refresh();
        $this->assertSame('Sora Strip Updated', $template->name);
        $this->assertCount(2, $template->versions);
        $this->assertSame('#ffffff', $template->versions()->where('version_number', 1)->firstOrFail()->design_json['canvas']['background_color']);
        $this->assertSame('#f8f6f1', $template->versions()->where('version_number', 2)->firstOrFail()->design_json['canvas']['background_color']);
    }

    public function test_designer_validates_missing_asset_tokens_and_canvas_bounds_without_creating_a_template(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $category = $this->createCategory();
        $design = $this->design($category, [
            'elements' => [
                $this->element('image', 'Missing asset', [
                    'asset_id' => null,
                    'asset_token' => 'not-uploaded',
                    'config' => ['x' => 550, 'width' => 100],
                ]),
            ],
        ]);

        $this->actingAs($admin)
            ->withHeader('Accept', 'application/json')
            ->post(route('admin.templates.designer.store'), [
                'design' => json_encode($design, JSON_THROW_ON_ERROR),
                'overlay' => $this->png('overlay.png', 600, 1800),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['elements.0.asset_token', 'elements.0.config']);

        $this->assertSame(0, StripTemplate::query()->count());
        $this->assertSame(0, StripAsset::query()->count());
    }

    public function test_designer_requires_authentication_and_rejects_non_template_roles(): void
    {
        $this->get(route('admin.templates.designer.create'))
            ->assertRedirect(route('login'));

        $visitor = $this->createUser('visitor');
        $this->actingAs($visitor)
            ->get(route('admin.templates.designer.create'))
            ->assertForbidden();

        $staff = $this->createUser(User::ROLE_STAFF);
        $this->actingAs($staff)
            ->get(route('staff.templates.designer.create'))
            ->assertOk()
            ->assertViewIs('templates.designer');
    }

    public function test_restoring_a_designer_snapshot_creates_a_new_version_and_keeps_old_session_overlay_available(): void
    {
        $staff = $this->createUser(User::ROLE_STAFF);
        $category = $this->createCategory();
        $this->actingAs($staff)
            ->post(route('staff.templates.designer.store'), [
                'design' => json_encode($this->design($category, [
                    'elements' => [$this->element('photo_slot', 'Photo 1')],
                ]), JSON_THROW_ON_ERROR),
                'overlay' => $this->png('designer-v1.png', 600, 1800),
            ])
            ->assertCreated();

        $template = StripTemplate::query()->firstOrFail();
        $versionOne = $template->versions()->firstOrFail();
        $updated = $this->design($category, [
            'name' => 'Updated Strip',
            'canvas' => ['background_color' => '#f8f6f1'],
            'elements' => [$this->element('photo_slot', 'Photo 1', [
                'config' => ['x' => 80],
            ])],
        ]);
        $this->post(route('staff.templates.designer.update', $template), [
            'design' => json_encode($updated, JSON_THROW_ON_ERROR),
            'overlay' => $this->png('designer-v2.png', 600, 1800),
        ])->assertOk()->assertJsonPath('version', 2);

        $versionTwo = $template->versions()->where('version_number', 2)->firstOrFail();
        $session = $this->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $versionTwo->id,
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ])->assertCreated()->json();

        $this->post(route('staff.templates.versions.restore', [$template, $versionOne]))
            ->assertRedirect(route('staff.templates.show', $template));

        $template->refresh();
        $versionThree = $template->versions()->firstOrFail();
        $this->assertSame(3, $versionThree->version_number);
        $this->assertSame('Sora Strip', $template->name);
        $this->assertSame('#ffffff', $template->canvas_json['background_color']);
        $this->assertSame(40, $template->elements()->firstOrFail()->config_json['x']);
        $this->assertSame($versionOne->overlay_asset_id, $versionThree->overlay_asset_id);
        $this->actingAs($staff)
            ->get(route('staff.templates.show', $template))
            ->assertOk()
            ->assertViewIs('templates.show')
            ->assertSee('Sora Strip')
            ->assertSee('Riwayat versi');
        $this->assertDatabaseHas('photobooth_sessions', [
            'id' => $session['id'],
            'template_version_id' => $versionTwo->id,
        ]);

        $this->delete(route('staff.templates.destroy', $template))
            ->assertRedirect(route('staff.templates.index'));
        $this->get(route('photobooth.templates.overlay', $versionTwo))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->postJson(route('photobooth.sessions.store'), [
            'template_version_id' => $versionThree->id,
            'photo_count' => 3,
            'countdown_seconds' => 3,
        ])->assertUnprocessable();

        $this->get(route('staff.templates.index', ['status' => 'archived']))
            ->assertOk()
            ->assertSee('Sora Strip');
        $this->get(route('staff.templates.show', $template->id))
            ->assertOk()
            ->assertSee('Riwayat versi');
        $this->patch(route('staff.templates.restore', $template->id))
            ->assertRedirect(route('staff.templates.index', ['status' => 'inactive']));

        $this->assertDatabaseHas('strip_templates', [
            'id' => $template->id,
            'deleted_at' => null,
            'is_active' => false,
        ]);
    }

    private function createUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function createCategory(): StripCategory
    {
        return StripCategory::query()->create([
            'name' => 'Events',
            'slug' => 'events',
            'is_active' => true,
        ]);
    }

    private function design(StripCategory $category, array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Sora Strip',
            'description' => 'Designed photostrip',
            'category_id' => $category->id,
            'canvas' => [
                'width' => 600,
                'height' => 1800,
                'resolution' => 300,
                'background_color' => '#ffffff',
                'background_image_asset_id' => null,
                'background_image_token' => null,
            ],
            'elements' => [],
        ], $overrides);
    }

    private function element(string $type, string $name, array $overrides = []): array
    {
        return array_replace_recursive([
            'element_type' => $type,
            'name' => $name,
            'layer_order' => 0,
            'asset_id' => null,
            'asset_token' => null,
            'config' => [
                'x' => 40,
                'y' => 50,
                'width' => 520,
                'height' => 400,
                'rotation' => 0,
                'hidden' => false,
                'locked' => false,
                'fill_color' => '#e8ecf3',
                'stroke_color' => '#ffffff',
                'stroke_width' => 8,
                'radius' => 16,
                'text' => '',
                'font_family' => 'Arial',
                'font_size' => 48,
                'align' => 'center',
                'bold' => false,
                'italic' => false,
                'shape' => 'rectangle',
            ],
        ], $overrides);
    }

    private function png(string $name, int $width, int $height): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height)->size(128);
    }
}
