<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStripDesignerRequest;
use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Services\MediaStorage;
use App\Services\StripDesignerManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StripDesignerController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', StripTemplate::class);
        $routePrefix = $this->routePrefix($request);

        return view('templates.designer', [
            'template' => null,
            'categories' => StripCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'routePrefix' => $routePrefix,
            'initialDesign' => [
                'name' => '',
                'description' => '',
                'category_id' => null,
                'canvas' => [
                    'width' => 600,
                    'height' => 1800,
                    'resolution' => 300,
                    'background_color' => '#ffffff',
                    'background_image_asset_id' => null,
                    'background_image_token' => null,
                    'background_image_url' => null,
                ],
                'elements' => [],
            ],
        ]);
    }

    public function edit(Request $request, StripTemplate $template): View
    {
        $this->authorize('update', $template);
        abort_unless($template->source_type === 'designer', 404);
        $template->load(['category', 'elements.asset', 'assets', 'versions']);
        $routePrefix = $this->routePrefix($request);
        $canvas = $template->canvas_json ?? [
            'width' => 600,
            'height' => 1800,
            'resolution' => 300,
            'background_color' => '#ffffff',
            'background_image_asset_id' => null,
        ];
        $backgroundAsset = $template->assets->firstWhere('id', $canvas['background_image_asset_id'] ?? null);
        $canvas['background_image_token'] = null;
        $canvas['background_image_url'] = $backgroundAsset
            ? route($routePrefix.'.templates.designer.assets.show', [$template, $backgroundAsset])
            : null;

        return view('templates.designer', [
            'template' => $template,
            'categories' => StripCategory::query()
                ->where('is_active', true)
                ->orWhere('id', $template->category_id)
                ->orderBy('name')
                ->get(),
            'routePrefix' => $routePrefix,
            'initialDesign' => [
                'name' => $template->name,
                'description' => $template->description,
                'category_id' => $template->category_id,
                'canvas' => $canvas,
                'elements' => $template->elements->map(fn ($element): array => [
                    'element_type' => $element->element_type,
                    'name' => $element->name,
                    'layer_order' => $element->layer_order,
                    'asset_id' => $element->asset_id,
                    'asset_token' => null,
                    'asset_url' => $element->asset
                        ? route($routePrefix.'.templates.designer.assets.show', [$template, $element->asset])
                        : null,
                    'config' => $element->config_json,
                ])->values()->all(),
            ],
        ]);
    }

    public function store(SaveStripDesignerRequest $request, StripDesignerManager $manager): JsonResponse
    {
        $template = $manager->create(
            $request->validated(),
            $request->file('overlay'),
            $request->file('assets', []),
            $request->user(),
        );

        return response()->json([
            'id' => $template->getKey(),
            'version' => $template->versions->first()?->version_number,
            'edit_url' => route($this->routePrefix($request).'.templates.designer.edit', $template),
            'library_url' => route($this->routePrefix($request).'.templates.index'),
        ], 201);
    }

    public function update(
        SaveStripDesignerRequest $request,
        StripTemplate $template,
        StripDesignerManager $manager,
    ): JsonResponse {
        abort_unless($template->source_type === 'designer', 404);

        $template = $manager->update(
            $template,
            $request->validated(),
            $request->file('overlay'),
            $request->file('assets', []),
            $request->user(),
        );

        return response()->json([
            'id' => $template->getKey(),
            'version' => $template->versions->first()?->version_number,
            'edit_url' => route($this->routePrefix($request).'.templates.designer.edit', $template),
            'library_url' => route($this->routePrefix($request).'.templates.index'),
        ]);
    }

    public function asset(
        Request $request,
        StripTemplate $template,
        StripAsset $asset,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $this->authorize('view', $template);
        abort_unless(
            (int) $asset->template_id === (int) $template->getKey()
                && $mediaStorage->exists($asset->disk, $asset->path),
            404,
        );

        return Storage::disk($mediaStorage->diskName($asset->disk))->response(
            $asset->path,
            basename($asset->path),
            [
                'Content-Type' => $asset->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    private function routePrefix(Request $request): string
    {
        return $request->user()->isAdmin() ? 'admin' : 'staff';
    }
}
