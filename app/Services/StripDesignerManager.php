<?php

namespace App\Services;

use App\Models\StripAsset;
use App\Models\StripTemplate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StripDesignerManager
{
    public function __construct(
        private readonly TemplateVersionService $versions,
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function create(array $data, UploadedFile $overlay, array $uploads, User $actor): StripTemplate
    {
        return $this->save(null, $data, $overlay, $uploads, $actor);
    }

    public function update(
        StripTemplate $template,
        array $data,
        UploadedFile $overlay,
        array $uploads,
        User $actor,
    ): StripTemplate {
        return $this->save($template, $data, $overlay, $uploads, $actor);
    }

    private function save(
        ?StripTemplate $existing,
        array $data,
        UploadedFile $overlay,
        array $uploads,
        User $actor,
    ): StripTemplate {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($existing, $data, $overlay, $uploads, $actor, &$storedPaths): StripTemplate {
                $template = $existing
                    ? StripTemplate::query()->lockForUpdate()->findOrFail($existing->getKey())
                    : StripTemplate::query()->create([
                        'category_id' => $data['category_id'],
                        'name' => $data['name'],
                        'description' => $data['description'] ?? null,
                        'source_type' => 'designer',
                        'is_active' => true,
                        'is_default' => false,
                        'canvas_json' => $data['canvas'],
                        'created_by' => $actor->getKey(),
                        'updated_by' => $actor->getKey(),
                    ]);

                if ($template->source_type !== 'designer') {
                    throw ValidationException::withMessages([
                        'template' => 'Hanya template Strip Designer yang dapat diedit dengan editor ini.',
                    ]);
                }

                $template->fill([
                    'category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'updated_by' => $actor->getKey(),
                ]);

                $newAssets = $this->storeUploadedAssets($template, $uploads, $actor, $storedPaths);
                $canvas = $data['canvas'];
                $backgroundId = $this->resolveAssetId(
                    $template,
                    $canvas['background_image_asset_id'] ?? null,
                    $canvas['background_image_token'] ?? null,
                    $newAssets,
                );
                unset($canvas['background_image_token']);
                $canvas['background_image_asset_id'] = $backgroundId;
                $template->canvas_json = $canvas;
                $template->save();

                $template->elements()->delete();
                foreach ($data['elements'] as $element) {
                    $assetId = $this->resolveElementAsset($template, $element, $newAssets);
                    $template->elements()->create([
                        'asset_id' => $assetId,
                        'element_type' => $element['element_type'],
                        'name' => $element['name'] ?? null,
                        'layer_order' => $element['layer_order'],
                        'config_json' => $element['config'],
                    ]);
                }

                $this->storeOverlay($template, $overlay, $actor, $storedPaths, $canvas);
                $this->versions->create($template, $actor);

                return $template->fresh(['category', 'assets', 'elements.asset', 'versions']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFiles($storedPaths, $exception);

            throw $exception;
        }
    }

    private function storeUploadedAssets(
        StripTemplate $template,
        array $uploads,
        User $actor,
        array &$storedPaths,
    ): array {
        $assets = [];

        foreach ($uploads as $token => $upload) {
            if (! $upload instanceof UploadedFile) {
                throw ValidationException::withMessages([
                    'assets' => 'File aset tidak valid.',
                ]);
            }

            $asset = $this->storeImageAsset($template, $upload, 'decoration', $actor, $storedPaths);
            $assets[(string) $token] = $asset;
        }

        return $assets;
    }

    private function storeImageAsset(
        StripTemplate $template,
        UploadedFile $file,
        string $type,
        User $actor,
        array &$storedPaths,
    ): StripAsset {
        $image = getimagesize($file->getRealPath());
        $sha256 = hash_file('sha256', $file->getRealPath());
        $extension = strtolower((string) $file->extension());

        if (
            $image === false
            || $sha256 === false
            || ! in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || ! in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)
        ) {
            throw ValidationException::withMessages([
                'assets' => 'File aset harus berupa PNG, JPEG, atau WebP yang valid.',
            ]);
        }

        $path = 'templates/'.$template->getKey().'/'.Str::uuid().'.'.$extension;
        $diskName = $this->mediaStorage->defaultDiskName();
        $storedPath = Storage::disk($diskName)->putFileAs(
            'templates/'.$template->getKey(),
            $file,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('File aset gagal disimpan ke penyimpanan.');
        }

        $storedPaths[] = $storedPath;

        return $template->assets()->create([
            'asset_type' => $type,
            'disk' => $diskName,
            'path' => $storedPath,
            'mime_type' => $image['mime'],
            'size_bytes' => $file->getSize(),
            'width' => $image[0],
            'height' => $image[1],
            'sha256' => $sha256,
            'created_by' => $actor->getKey(),
        ]);
    }

    private function resolveAssetId(
        StripTemplate $template,
        ?int $assetId,
        ?string $assetToken,
        array $newAssets,
    ): ?int {
        if ($assetToken !== null) {
            $asset = $newAssets[$assetToken] ?? null;
            if (! $asset) {
                throw ValidationException::withMessages([
                    'canvas.background_image_token' => 'Aset background tidak ditemukan.',
                ]);
            }

            return $asset->getKey();
        }

        if ($assetId === null) {
            return null;
        }

        return $this->ownedAsset($template, $assetId)->getKey();
    }

    private function resolveElementAsset(StripTemplate $template, array $element, array $newAssets): ?int
    {
        $assetId = $element['asset_id'] ?? null;
        $assetToken = $element['asset_token'] ?? null;

        if (($element['element_type'] ?? null) !== 'image') {
            if ($assetId !== null || $assetToken !== null) {
                throw ValidationException::withMessages([
                    'elements' => 'Hanya elemen gambar yang dapat menggunakan aset gambar.',
                ]);
            }

            return null;
        }

        if ($assetToken !== null) {
            $asset = $newAssets[$assetToken] ?? null;
            if (! $asset) {
                throw ValidationException::withMessages([
                    'elements' => 'File gambar tidak ditemukan.',
                ]);
            }

            return $asset->getKey();
        }

        if ($assetId === null) {
            throw ValidationException::withMessages([
                'elements' => 'Elemen gambar harus memiliki file.',
            ]);
        }

        return $this->ownedAsset($template, (int) $assetId)->getKey();
    }

    private function ownedAsset(StripTemplate $template, int $assetId): StripAsset
    {
        return $template->assets()
            ->whereKey($assetId)
            ->firstOrFail();
    }

    private function storeOverlay(
        StripTemplate $template,
        UploadedFile $overlay,
        User $actor,
        array &$storedPaths,
        array $canvas,
    ): StripAsset {
        $image = getimagesize($overlay->getRealPath());
        $sha256 = hash_file('sha256', $overlay->getRealPath());

        if (
            $image === false
            || $sha256 === false
            || $image['mime'] !== 'image/png'
            || $image[0] !== (int) $canvas['width']
            || $image[1] !== (int) $canvas['height']
        ) {
            throw ValidationException::withMessages([
                'overlay' => 'Overlay PNG harus sesuai dengan ukuran canvas.',
            ]);
        }

        return $this->storeImageAsset($template, $overlay, 'overlay', $actor, $storedPaths);
    }

    private function removeStoredFiles(array $paths, Throwable $cause): void
    {
        foreach (array_unique($paths) as $path) {
            try {
                $diskName = $this->mediaStorage->defaultDiskName();
                $disk = Storage::disk($diskName);

                if ($disk->exists($path) && ! $disk->delete($path)) {
                    Log::critical('Failed to clean up a Strip Designer upload after a database error.', [
                        'disk' => $diskName,
                        'path' => $path,
                        'exception' => $cause,
                    ]);
                }
            } catch (Throwable $cleanupException) {
                Log::critical('Failed to clean up a Strip Designer upload after a database error.', [
                    'disk' => config('filesystems.default', 'local'),
                    'path' => $path,
                    'exception' => $cleanupException,
                    'original_exception' => $cause,
                ]);
            }
        }
    }
}
