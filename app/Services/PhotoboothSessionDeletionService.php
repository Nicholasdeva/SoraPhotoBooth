<?php

namespace App\Services;

use App\Models\PhotoboothSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PhotoboothSessionDeletionService
{
    public function __construct(
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function delete(PhotoboothSession $session): void
    {
        [$sessionId, $disks] = DB::transaction(function () use ($session): array {
            $lockedSession = PhotoboothSession::query()
                ->lockForUpdate()
                ->findOrFail($session->getKey());

            if ($lockedSession->status !== 'completed') {
                throw ValidationException::withMessages([
                    'session' => 'Hanya sesi yang sudah selesai yang dapat dihapus.',
                ]);
            }

            $sessionId = (int) $lockedSession->getKey();
            $ownedPrefix = 'photobooth/'.$sessionId.'/';
            $disks = [$this->mediaStorage->defaultDiskName()];
            $addDisk = static function (mixed $disk) use (&$disks): void {
                if (is_string($disk) && $disk !== '' && ! in_array($disk, $disks, true)) {
                    $disks[] = $disk;
                }
            };
            $addOwnedPath = static function (mixed $disk, mixed $path) use (&$disks, $addDisk, $ownedPrefix): void {
                if (is_string($path) && str_starts_with($path, $ownedPrefix)) {
                    $addDisk($disk ?: 'local');
                }
            };

            $addOwnedPath($lockedSession->composition_disk, $lockedSession->composition_path);
            $photos = $lockedSession->photos()->get();

            foreach ($photos as $photo) {
                $addOwnedPath($photo->original_disk, $photo->original_path);
                $addOwnedPath($photo->rendered_disk, $photo->rendered_path);
                $this->collectMetadataPaths($photo->metadata_json ?? [], $addOwnedPath);
            }

            foreach ($lockedSession->metadata_json ?? [] as $value) {
                if (is_array($value)) {
                    $this->collectMetadataPaths($value, $addOwnedPath);
                }
            }

            // Delete child rows explicitly because the schema uses restrictOnDelete.
            $lockedSession->photos()->delete();
            $lockedSession->delete();

            return [$sessionId, $disks];
        });

        $ownedDirectory = 'photobooth/'.$sessionId;

        try {
            foreach ($disks as $diskName) {
                $disk = Storage::disk($diskName);

                if ($disk->directoryExists($ownedDirectory) && ! $disk->deleteDirectory($ownedDirectory)) {
                    throw new PhotoboothSessionFileCleanupException('File sesi gagal dihapus dari disk '.$diskName.'.');
                }
            }
        } catch (PhotoboothSessionFileCleanupException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new PhotoboothSessionFileCleanupException('Penyimpanan sesi gagal dibersihkan.', previous: $exception);
        }
    }

    private function collectMetadataPaths(array $metadata, callable $addOwnedPath): void
    {
        foreach ($metadata as $key => $value) {
            if (is_array($value)) {
                if (array_key_exists('path', $value)) {
                    $addOwnedPath($value['disk'] ?? 'local', $value['path']);
                }

                $this->collectMetadataPaths($value, $addOwnedPath);
            }
        }
    }
}
