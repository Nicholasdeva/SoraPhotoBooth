<?php

namespace Tests\Feature;

use App\Models\PhotoboothSession;
use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripElement;
use App\Models\StripTemplate;
use App\Models\User;
use App\Services\TemplateVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Tests\TestCase;

class TemplateVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sessions_keep_an_immutable_template_design_snapshot(): void
    {
        $category = StripCategory::query()->create([
            'name' => 'Wedding',
            'slug' => 'wedding',
        ]);
        $template = StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Classic Strip',
            'source_type' => 'designer',
        ]);
        StripElement::query()->create([
            'template_id' => $template->id,
            'element_type' => 'photo_slot',
            'name' => 'First slot',
            'layer_order' => 1,
            'config_json' => ['x' => 10, 'y' => 20],
        ]);

        $version = app(TemplateVersionService::class)->create($template);
        $session = PhotoboothSession::query()->create([
            'template_version_id' => $version->id,
            'status' => 'created',
        ]);

        $template->update(['name' => 'Updated Strip', 'is_active' => false]);
        $category->update(['name' => 'Wedding Archive']);
        $template->elements()->first()->update(['config_json' => ['x' => 99, 'y' => 99]]);

        $snapshot = $session->fresh()->templateVersion;
        $this->assertSame('Classic Strip', $snapshot->name_snapshot);
        $this->assertSame('Wedding', $snapshot->category_name_snapshot);
        $this->assertSame(10, $snapshot->design_json['elements'][0]['config']['x']);
        $this->assertSame(1, $snapshot->version_number);

        try {
            $snapshot->update(['name_snapshot' => 'Changed history']);
            $this->fail('A historical template version must not be editable.');
        } catch (LogicException) {
            $this->assertSame('Classic Strip', $snapshot->fresh()->name_snapshot);
        }
    }

    public function test_versions_are_numbered_sequentially(): void
    {
        $category = StripCategory::query()->create([
            'name' => 'Birthday',
            'slug' => 'birthday',
        ]);
        $template = StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Birthday Strip',
            'source_type' => 'designer',
        ]);
        $service = app(TemplateVersionService::class);

        $this->assertSame(1, $service->create($template)->version_number);
        $template->update(['name' => 'Birthday Strip Updated']);
        $this->assertSame(2, $service->create($template)->version_number);
    }

    public function test_overlay_replacement_creates_a_new_version_without_changing_the_old_asset(): void
    {
        $category = StripCategory::query()->create([
            'name' => 'Event',
            'slug' => 'event',
        ]);
        $template = StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Event Strip',
            'source_type' => 'png',
        ]);
        $firstAsset = $this->createOverlay($template, 'templates/old-overlay.png');
        $service = app(TemplateVersionService::class);
        $firstVersion = $service->create($template);

        $secondAsset = $this->createOverlay($template, 'templates/new-overlay.png');
        $secondVersion = $service->create($template);

        $this->assertSame($firstAsset->id, $firstVersion->overlay_asset_id);
        $this->assertSame($secondAsset->id, $secondVersion->overlay_asset_id);
        $this->assertSame('templates/old-overlay.png', $firstVersion->design_json['overlay']['path']);
        $this->assertSame('templates/new-overlay.png', $secondVersion->design_json['overlay']['path']);

        $this->expectException(LogicException::class);
        $firstAsset->update(['path' => 'templates/replaced-overlay.png']);
    }

    public function test_template_policy_only_allows_active_admin_and_staff_accounts(): void
    {
        $staff = new User(['role' => User::ROLE_STAFF, 'is_active' => true]);
        $unknownRole = new User(['role' => 'visitor', 'is_active' => true]);

        $this->assertTrue(Gate::forUser($staff)->allows('create', StripTemplate::class));
        $this->assertFalse(Gate::forUser($unknownRole)->allows('create', StripTemplate::class));
    }

    private function createOverlay(StripTemplate $template, string $path): StripAsset
    {
        return $template->assets()->create([
            'asset_type' => 'overlay',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'width' => 600,
            'height' => 1800,
        ]);
    }
}
