<?php

namespace App\Services;

use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StripTemplateManager
{
    public function __construct(
        private readonly TemplateVersionService $versions,
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function create(array $data, UploadedFile $png, User $actor): StripTemplate
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $png, $actor, &$storedPaths): StripTemplate {
                $template = StripTemplate::query()->create([
                    'category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'canvas_json' => ($data['photo_slots_confirmed'] ?? false)
                        ? ['photo_slots' => $this->normalizePhotoSlots($data['photo_slots'] ?? [])]
                        : null,
                    'source_type' => 'png',
                    'is_active' => $data['is_active'],
                    'is_default' => false,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);

                $this->storeUploadedOverlay($template, $png, $actor, $storedPaths);
                $this->applyDefault($template, (bool) $data['is_default'], $actor);
                $this->versions->create($template, $actor);

                return $template->fresh(['category', 'assets']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths, $exception);

            throw $exception;
        }
    }

    public function update(StripTemplate $template, array $data, ?UploadedFile $png, User $actor): StripTemplate
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($template, $data, $png, $actor, &$storedPaths): StripTemplate {
                $template = StripTemplate::query()
                    ->lockForUpdate()
                    ->findOrFail($template->getKey());

                $slotsConfirmed = (bool) ($data['photo_slots_confirmed'] ?? false);
                $photoSlots = $slotsConfirmed
                    ? $this->normalizePhotoSlots($data['photo_slots'] ?? [])
                    : null;
                $slotsChanged = $slotsConfirmed
                    && $this->normalizePhotoSlots($template->canvas_json['photo_slots'] ?? []) !== $photoSlots;
                $designChanged = $png !== null
                    || $template->name !== $data['name']
                    || $template->description !== ($data['description'] ?? null)
                    || $template->category_id !== (int) $data['category_id']
                    || $slotsChanged;

                if ($designChanged && ! $template->versions()->exists()) {
                    $this->versions->create($template, $actor);
                }

                $template->fill([
                    'category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'is_active' => $data['is_active'],
                    'updated_by' => $actor->getKey(),
                ]);

                if ($png !== null) {
                    $template->source_type = 'png';
                }

                $this->applyDefault($template, (bool) $data['is_default'], $actor, false);
                $template->save();

                if ($png !== null) {
                    $this->storeUploadedOverlay($template, $png, $actor, $storedPaths);
                }

                if ($slotsConfirmed) {
                    $canvas = $template->canvas_json ?? [];
                    if ($photoSlots === []) {
                        unset($canvas['photo_slots']);
                    } else {
                        $canvas['photo_slots'] = $photoSlots;
                    }
                    $template->canvas_json = $canvas === [] ? null : $canvas;
                    $template->save();
                }

                if ($designChanged) {
                    $this->versions->create($template, $actor);
                }

                return $template->fresh(['category', 'assets']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths, $exception);

            throw $exception;
        }
    }

    public function setActive(StripTemplate $template, bool $active, User $actor): StripTemplate
    {
        return DB::transaction(function () use ($template, $active, $actor): StripTemplate {
            $template = StripTemplate::query()
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            $template->is_active = $active;
            $template->updated_by = $actor->getKey();

            if (! $active) {
                $template->is_default = false;
            }

            $template->save();

            return $template;
        });
    }

    public function setDefault(StripTemplate $template, User $actor): StripTemplate
    {
        return DB::transaction(function () use ($template, $actor): StripTemplate {
            $template = StripTemplate::query()
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            if (! $template->is_active) {
                throw ValidationException::withMessages([
                    'template' => 'Template nonaktif tidak dapat dijadikan default.',
                ]);
            }

            $this->applyDefault($template, true, $actor);

            return $template->fresh();
        });
    }

    public function duplicate(StripTemplate $source, User $actor): StripTemplate
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($source, $actor, &$storedPaths): StripTemplate {
                $source = StripTemplate::query()
                    ->with(['assets', 'elements', 'versions'])
                    ->lockForUpdate()
                    ->findOrFail($source->getKey());

                if (
                    $source->source_type === 'png'
                    && ! $source->assets->contains(fn (StripAsset $asset): bool => $asset->asset_type === 'overlay')
                ) {
                    throw ValidationException::withMessages([
                        'File overlay PNG template tidak tersedia.',
                    ]);
                }

                $copy = StripTemplate::query()->create([
                    'category_id' => $source->category_id,
                    'name' => $this->duplicateName($source->name),
                    'description' => $source->description,
                    'canvas_json' => $source->canvas_json,
                    'source_type' => $source->source_type,
                    'is_active' => false,
                    'is_default' => false,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);

                $diskName = $this->mediaStorage->defaultDiskName();
                $assetIdMap = [];

                foreach ($source->assets as $sourceAsset) {
                    $extension = strtolower(pathinfo($sourceAsset->path, PATHINFO_EXTENSION));
                    $sourceDisk = $this->mediaStorage->diskName($sourceAsset->disk);

                    if (
                        ! preg_match('/\A[a-z0-9]{1,10}\z/', $extension)
                        || ! $this->mediaStorage->exists($sourceDisk, $sourceAsset->path)
                    ) {
                        throw ValidationException::withMessages([
                            'template' => 'Semua file aset template harus tersedia di penyimpanannya.',
                        ]);
                    }

                    $path = 'templates/'.$copy->getKey().'/'.Str::uuid().'.'.$extension;
                    $storedPaths[] = $path;

                    $this->mediaStorage->copy($sourceDisk, $sourceAsset->path, $diskName, $path);
                    $copyAsset = $copy->assets()->create([
                        'asset_type' => $sourceAsset->asset_type,
                        'disk' => $diskName,
                        'path' => $path,
                        'mime_type' => $sourceAsset->mime_type,
                        'size_bytes' => $sourceAsset->size_bytes,
                        'width' => $sourceAsset->width,
                        'height' => $sourceAsset->height,
                        'sha256' => $sourceAsset->sha256,
                        'created_by' => $actor->getKey(),
                    ]);

                    $assetIdMap[$sourceAsset->getKey()] = $copyAsset->getKey();
                }

                $canvas = $copy->canvas_json;
                $backgroundAssetId = $canvas['background_image_asset_id'] ?? null;
                if ($backgroundAssetId !== null) {
                    if (! isset($assetIdMap[$backgroundAssetId])) {
                        throw ValidationException::withMessages([
                            'template' => 'Aset background template tidak tersedia.',
                        ]);
                    }

                    $canvas['background_image_asset_id'] = $assetIdMap[$backgroundAssetId];
                    $copy->canvas_json = $canvas;
                    $copy->save();
                }

                foreach ($source->elements as $element) {
                    if ($element->asset_id !== null && ! isset($assetIdMap[$element->asset_id])) {
                        throw ValidationException::withMessages([
                            'template' => 'Aset yang digunakan elemen template tidak tersedia.',
                        ]);
                    }

                    $copy->elements()->create([
                        'asset_id' => $element->asset_id === null ? null : $assetIdMap[$element->asset_id],
                        'element_type' => $element->element_type,
                        'name' => $element->name,
                        'layer_order' => $element->layer_order,
                        'config_json' => $element->config_json,
                    ]);
                }

                $currentVersion = $source->versions->first();
                $currentOverlayId = $currentVersion?->overlay_asset_id
                    ? ($assetIdMap[$currentVersion->overlay_asset_id] ?? null)
                    : null;
                $currentOverlay = $currentOverlayId
                    ? $copy->assets()->find($currentOverlayId)
                    : null;

                $this->versions->create($copy, $actor, $currentOverlay);

                return $copy->fresh(['category', 'assets']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths, $exception);

            throw $exception;
        }
    }

    public function archive(StripTemplate $template, User $actor): void
    {
        DB::transaction(function () use ($template, $actor): void {
            $template = StripTemplate::query()
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            $template->is_default = false;
            $template->is_active = false;
            $template->updated_by = $actor->getKey();
            $template->save();
            $template->delete();
        });
    }

    public function restore(StripTemplate $template, User $actor): StripTemplate
    {
        return DB::transaction(function () use ($template, $actor): StripTemplate {
            $template = StripTemplate::withTrashed()
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            if (! $template->trashed()) {
                throw ValidationException::withMessages([
                    'template' => 'Template ini tidak sedang diarsipkan.',
                ]);
            }

            $template->restore();
            $template->updated_by = $actor->getKey();
            $template->is_active = false;
            $template->is_default = false;
            $template->save();

            return $template->fresh(['category']);
        });
    }

    public function restoreVersion(
        StripTemplate $template,
        StripTemplateVersion $version,
        User $actor,
    ): StripTemplateVersion {
        return DB::transaction(function () use ($template, $version, $actor): StripTemplateVersion {
            $template = StripTemplate::query()
                ->lockForUpdate()
                ->findOrFail($template->getKey());
            $version = StripTemplateVersion::query()
                ->where('template_id', $template->getKey())
                ->with('overlayAsset')
                ->lockForUpdate()
                ->findOrFail($version->getKey());
            $snapshot = $version->design_json;
            $overlay = $version->overlayAsset;

            if (
                ! is_array($snapshot)
                || ! in_array($version->source_type_snapshot, ['png', 'designer'], true)
                || ! $overlay
                || ! $this->mediaStorage->exists($overlay->disk, $overlay->path)
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Snapshot atau file overlay versi ini tidak tersedia untuk dipulihkan.',
                ]);
            }

            $metadata = $snapshot['metadata'] ?? [];
            $categoryId = (int) ($metadata['category_id'] ?? 0);
            if (! $categoryId || ! StripCategory::query()->whereKey($categoryId)->exists()) {
                $categoryId = StripCategory::query()
                    ->where('name', $version->category_name_snapshot)
                    ->value('id') ?? $template->category_id;
            }

            $template->fill([
                'name' => $version->name_snapshot,
                'description' => $metadata['description'] ?? null,
                'category_id' => $categoryId,
                'source_type' => $version->source_type_snapshot,
                'updated_by' => $actor->getKey(),
            ]);

            if ($version->source_type_snapshot === 'designer') {
                $this->restoreDesignerSnapshot($template, $snapshot);
            } else {
                $canvas = $snapshot['canvas'] ?? null;
                $template->canvas_json = is_array($canvas) ? $canvas : null;
                $template->elements()->delete();
            }

            $template->save();

            return $this->versions->create($template, $actor, $overlay);
        });
    }

    private function restoreDesignerSnapshot(StripTemplate $template, array $snapshot): void
    {
        $canvas = $snapshot['canvas'] ?? null;
        $elements = $snapshot['elements'] ?? null;

        if (! is_array($canvas) || ! is_array($elements)) {
            throw ValidationException::withMessages([
                'version' => 'Snapshot Designer tidak memiliki struktur canvas dan elemen yang valid.',
            ]);
        }

        $background = $canvas['background_image'] ?? null;
        if (is_array($background) && isset($background['path'])) {
            $canvas['background_image_asset_id'] = $this->snapshotAsset($template, $background)->getKey();
        } elseif (! empty($canvas['background_image_asset_id'])) {
            $canvas['background_image_asset_id'] = $this->ownedAsset(
                $template,
                (int) $canvas['background_image_asset_id'],
            )->getKey();
        } else {
            $canvas['background_image_asset_id'] = null;
        }
        unset($canvas['background_image'], $canvas['background_image_token']);

        $template->canvas_json = $canvas;
        $template->save();
        $template->elements()->delete();

        foreach ($elements as $element) {
            if (! is_array($element) || ! is_array($element['config'] ?? null)) {
                throw ValidationException::withMessages([
                    'version' => 'Snapshot Designer berisi elemen yang tidak valid.',
                ]);
            }

            $asset = $element['asset'] ?? null;
            $assetId = is_array($asset) && isset($asset['path'])
                ? $this->snapshotAsset($template, $asset)->getKey()
                : null;

            $template->elements()->create([
                'asset_id' => $assetId,
                'element_type' => $element['element_type'],
                'name' => $element['name'] ?? null,
                'layer_order' => $element['layer_order'] ?? 0,
                'config_json' => $element['config'],
            ]);
        }
    }

    private function snapshotAsset(StripTemplate $template, array $snapshot): StripAsset
    {
        $asset = $template->assets()
            ->where('disk', $snapshot['disk'] ?? '')
            ->where('path', $snapshot['path'] ?? '')
            ->first();

        if (! $asset || ! $this->mediaStorage->exists($asset->disk, $asset->path)) {
            throw ValidationException::withMessages([
                'version' => 'Aset yang diperlukan oleh snapshot sudah tidak tersedia.',
            ]);
        }

        return $asset;
    }

    private function normalizePhotoSlots(mixed $slots): array
    {
        if (! is_array($slots)) {
            return [];
        }

        return array_map(static fn (array $slot): array => [
            'x' => round((float) ($slot['x'] ?? 0), 6),
            'y' => round((float) ($slot['y'] ?? 0), 6),
            'width' => round((float) ($slot['width'] ?? 0), 6),
            'height' => round((float) ($slot['height'] ?? 0), 6),
        ], $slots);
    }

    private function applyDefault(
        StripTemplate $template,
        bool $isDefault,
        User $actor,
        bool $save = true,
    ): void {
        if ($isDefault && ! $template->is_active) {
            throw ValidationException::withMessages([
                'is_default' => 'Template default harus dalam keadaan aktif.',
            ]);
        }

        if ($isDefault) {
            StripTemplate::query()
                ->where('is_default', true)
                ->where('id', '<>', $template->getKey())
                ->update([
                    'is_default' => false,
                    'updated_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);
        }

        $template->is_default = $isDefault;
        $template->updated_by = $actor->getKey();

        if ($save) {
            $template->save();
        }
    }

    private function storeUploadedOverlay(
        StripTemplate $template,
        UploadedFile $png,
        User $actor,
        array &$storedPaths,
    ): StripAsset {
        $path = 'templates/'.$template->getKey().'/'.Str::uuid().'.png';
        $diskName = $this->mediaStorage->defaultDiskName();
        $storedPath = Storage::disk($diskName)->putFileAs(
            'templates/'.$template->getKey(),
            $png,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('File PNG gagal disimpan ke penyimpanan.');
        }

        $storedPaths[] = $storedPath;
        $image = getimagesize($png->getRealPath());
        $sha256 = hash_file('sha256', $png->getRealPath());

        if ($image === false || $sha256 === false || $image['mime'] !== 'image/png') {
            throw new RuntimeException('File PNG gagal diverifikasi setelah upload.');
        }

        return $template->assets()->create([
            'asset_type' => 'overlay',
            'disk' => $diskName,
            'path' => $storedPath,
            'mime_type' => 'image/png',
            'size_bytes' => $png->getSize(),
            'width' => $image[0],
            'height' => $image[1],
            'sha256' => $sha256,
            'created_by' => $actor->getKey(),
        ]);
    }

    private function duplicateName(string $name): string
    {
        $candidate = Str::limit($name.' (salinan)', 150, '');
        $number = 2;

        while (StripTemplate::query()->where('name', $candidate)->exists()) {
            $suffix = ' (salinan '.$number++.')';
            $candidate = Str::limit($name, 150 - Str::length($suffix), '').$suffix;
        }

        return $candidate;
    }

    private function removeStoredFiles(array $paths, Throwable $cause): void
    {
        foreach (array_unique($paths) as $path) {
            try {
                $diskName = $this->mediaStorage->defaultDiskName();
                $disk = Storage::disk($diskName);

                if ($disk->exists($path) && ! $disk->delete($path)) {
                    Log::critical('Failed to clean up a template upload after a database error.', [
                        'disk' => $diskName,
                        'path' => $path,
                        'exception' => $cause,
                    ]);
                }
            } catch (Throwable $cleanupException) {
                Log::critical('Failed to clean up a template upload after a database error.', [
                    'disk' => config('filesystems.default', 'local'),
                    'path' => $path,
                    'exception' => $cleanupException,
                    'original_exception' => $cause,
                ]);
            }
        }
    }
}
