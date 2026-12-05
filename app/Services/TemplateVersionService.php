<?php

namespace App\Services;

use App\Models\StripAsset;
use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TemplateVersionService
{
    public function create(
        StripTemplate $template,
        ?User $actor = null,
        ?StripAsset $overlayOverride = null,
    ): StripTemplateVersion {
        return DB::transaction(function () use ($template, $actor, $overlayOverride): StripTemplateVersion {
            $template = StripTemplate::query()
                ->with(['category', 'elements.asset', 'assets'])
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            if ($overlayOverride && (
                (int) $overlayOverride->template_id !== (int) $template->getKey()
                || $overlayOverride->asset_type !== 'overlay'
                || $overlayOverride->disk !== 'local'
            )) {
                throw ValidationException::withMessages([
                    'version' => 'Overlay versi harus menjadi aset lokal milik template ini.',
                ]);
            }

            $overlayAsset = $overlayOverride ?? $template->assets()
                ->where('asset_type', 'overlay')
                ->latest('id')
                ->first();

            $elements = $template->elements->map(fn ($element): array => [
                'element_type' => $element->element_type,
                'name' => $element->name,
                'layer_order' => $element->layer_order,
                'config' => $element->config_json,
                'asset' => $element->asset ? [
                    'disk' => $element->asset->disk,
                    'path' => $element->asset->path,
                    'mime_type' => $element->asset->mime_type,
                ] : null,
            ])->values()->all();

            $canvas = $template->canvas_json;
            if (is_array($canvas)) {
                $backgroundAsset = $template->assets->firstWhere(
                    'id',
                    $canvas['background_image_asset_id'] ?? null,
                );
                $canvas['background_image'] = $backgroundAsset ? [
                    'disk' => $backgroundAsset->disk,
                    'path' => $backgroundAsset->path,
                    'mime_type' => $backgroundAsset->mime_type,
                    'width' => $backgroundAsset->width,
                    'height' => $backgroundAsset->height,
                ] : null;
            }

            $design = [
                'metadata' => [
                    'description' => $template->description,
                    'category_id' => $template->category_id,
                ],
                'canvas' => $canvas,
                'elements' => $elements,
                'overlay' => $overlayAsset ? [
                    'disk' => $overlayAsset->disk,
                    'path' => $overlayAsset->path,
                    'mime_type' => $overlayAsset->mime_type,
                    'width' => $overlayAsset->width,
                    'height' => $overlayAsset->height,
                ] : null,
            ];

            $versionNumber = ((int) $template->versions()->max('version_number')) + 1;

            return $template->versions()->create([
                'version_number' => $versionNumber,
                'name_snapshot' => $template->name,
                'category_name_snapshot' => $template->category->name,
                'source_type_snapshot' => $template->source_type,
                'design_json' => $design,
                'overlay_asset_id' => $overlayAsset?->getKey(),
                'created_by' => $actor?->getKey(),
            ]);
        });
    }
}
