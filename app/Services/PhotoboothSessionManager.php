<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\PhotoboothSession;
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

class PhotoboothSessionManager
{
    public function __construct(
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function start(array $data, User $operator): PhotoboothSession
    {
        $version = StripTemplateVersion::query()
            ->with('template.category')
            ->findOrFail($data['template_version_id']);

        $template = $version->template;
        $overlay = $version->design_json['overlay'] ?? null;

        if (
            ! $template
            || $template->trashed()
            || ! $template->is_active
            || ! $template->category?->is_active
            || (int) $template->versions()->max('version_number') !== $version->version_number
            || ! is_array($overlay)
            || ! is_string($overlay['disk'] ?? null)
            || ! is_string($overlay['path'] ?? null)
            || ! $this->mediaStorage->exists($overlay['disk'], $overlay['path'])
        ) {
            throw ValidationException::withMessages([
                'template_version_id' => 'Template tidak tersedia atau versi terbarunya tidak memiliki overlay PNG.',
            ]);
        }

        return PhotoboothSession::query()->create([
            'template_version_id' => $version->getKey(),
            'operator_id' => $operator->getKey(),
            'status' => 'capturing',
            'photo_count' => $data['photo_count'],
            'countdown_seconds' => $data['countdown_seconds'],
            'started_at' => now(),
            'metadata_json' => [
                'camera_source' => 'browser-media',
                'sony_camera_bridge' => [
                    'connected' => false,
                    'remote_shutter' => false,
                    'file_transfer' => false,
                ],
            ],
        ]);
    }

    public function storePhoto(
        PhotoboothSession $session,
        int $position,
        UploadedFile $image,
        User $operator,
    ): Photo {
        return $this->persistPhoto(
            $session,
            $position,
            $image,
            $operator,
            [
                'source' => 'browser-media-preview',
                'mime_type' => $image->getMimeType(),
                'size_bytes' => $image->getSize(),
            ],
        );
    }

    public function importOriginalPhoto(
        PhotoboothSession $session,
        int $position,
        UploadedFile $image,
        ?UploadedFile $rawFile,
        User $operator,
    ): Photo {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);

        if ($position < 1 || $position > $session->photo_count) {
            throw ValidationException::withMessages([
                'position' => 'Posisi foto berada di luar jumlah foto sesi ini.',
            ]);
        }

        $imageInfo = @getimagesize($image->getRealPath());
        if (
            $imageInfo === false
            || $imageInfo['mime'] !== 'image/jpeg'
            || ! in_array(strtolower($image->getClientOriginalExtension()), ['jpg', 'jpeg'], true)
        ) {
            throw ValidationException::withMessages([
                'photo' => 'Impor harus menggunakan file JPEG asli yang valid.',
            ]);
        }

        if ($rawFile && strtolower($rawFile->getClientOriginalExtension()) !== 'arw') {
            throw ValidationException::withMessages([
                'raw_file' => 'File RAW pendamping harus menggunakan format ARW.',
            ]);
        }

        $sha256 = hash_file('sha256', $image->getRealPath());
        if (! is_string($sha256)) {
            throw new RuntimeException('Checksum foto impor tidak dapat dihitung.');
        }

        $importMetadata = [
            'method' => 'manual-file-import',
            'imported_at' => now()->toIso8601String(),
            'sha256' => $sha256,
            'width' => $imageInfo[0],
            'height' => $imageInfo[1],
            'camera_exif' => $this->readCameraExif($image->getRealPath()),
        ];

        if ($rawFile) {
            $rawSha256 = hash_file('sha256', $rawFile->getRealPath());
            if (! is_string($rawSha256)) {
                throw new RuntimeException('Checksum file ARW tidak dapat dihitung.');
            }

            $importMetadata['raw_file'] = [
                'sha256' => $rawSha256,
                'size_bytes' => $rawFile->getSize(),
            ];
        }

        return $this->persistPhoto(
            $session,
            $position,
            $image,
            $operator,
            [
                'source' => 'manual-file-import',
                'mime_type' => 'image/jpeg',
                'size_bytes' => $image->getSize(),
                'import' => $importMetadata,
            ],
            $rawFile,
        );
    }

    private function persistPhoto(
        PhotoboothSession $session,
        int $position,
        UploadedFile $image,
        User $operator,
        array $metadata,
        ?UploadedFile $rawFile = null,
    ): Photo {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);

        if ($position < 1 || $position > $session->photo_count) {
            throw ValidationException::withMessages([
                'position' => 'Posisi foto berada di luar jumlah foto sesi ini.',
            ]);
        }

        $diskName = $this->mediaStorage->defaultDiskName();
        $disk = Storage::disk($diskName);
        $path = 'photobooth/'.$session->getKey().'/photos/'.Str::uuid().'.jpg';
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/photos',
            $image,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Foto gagal disimpan ke penyimpanan.');
        }

        $storedRawPath = null;
        if ($rawFile) {
            $storedRawPath = $disk->putFileAs(
                'photobooth/'.$session->getKey().'/photos/originals',
                $rawFile,
                Str::uuid().'.arw',
            );
            if (! is_string($storedRawPath)) {
                $this->removeStoredFile($diskName, $storedPath, new RuntimeException('File ARW gagal disimpan.'));

                throw new RuntimeException('File ARW gagal disimpan ke penyimpanan.');
            }
            $metadata['import']['raw_file']['disk'] = $diskName;
            $metadata['import']['raw_file']['path'] = $storedRawPath;
        }

        try {
            $previousPath = null;
            $previousDisk = null;
            $previousRenderedPath = null;
            $previousRenderedDisk = null;
            $previousRawPath = null;
            $previousRawDisk = null;
            $photo = DB::transaction(function () use (
                $session,
                $position,
                $operator,
                $diskName,
                $storedPath,
                $metadata,
                &$previousPath,
                &$previousDisk,
                &$previousRenderedPath,
                &$previousRenderedDisk,
                &$previousRawPath,
                &$previousRawDisk,
            ): Photo {
                $lockedSession = PhotoboothSession::query()
                    ->lockForUpdate()
                    ->findOrFail($session->getKey());

                $this->authorizeOperator($lockedSession, $operator);
                $this->assertCapturing($lockedSession);

                if ($position > $lockedSession->photo_count) {
                    throw ValidationException::withMessages([
                        'position' => 'Posisi foto berada di luar jumlah foto sesi ini.',
                    ]);
                }

                if (isset($metadata['import']['sha256'])) {
                    $duplicate = Photo::query()
                        ->where('metadata_json->import->sha256', $metadata['import']['sha256'])
                        ->where(function ($query) use ($lockedSession, $position) {
                            $query->where('session_id', '!=', $lockedSession->getKey())
                                ->orWhere('position', '!=', $position);
                        })
                        ->first();

                    if ($duplicate) {
                        throw ValidationException::withMessages([
                            'photo' => 'File JPEG ini sudah terhubung ke foto lain.',
                        ]);
                    }
                }

                $photo = Photo::query()->firstOrNew([
                    'session_id' => $lockedSession->getKey(),
                    'position' => $position,
                ]);
                $previousPath = $photo->exists ? $photo->original_path : null;
                $previousDisk = $photo->exists ? $this->mediaStorage->diskName($photo->original_disk) : null;
                $previousRenderedPath = $photo->exists ? $photo->rendered_path : null;
                $previousRenderedDisk = $photo->exists ? $this->mediaStorage->diskName($photo->rendered_disk) : null;
                $previousRawFile = $photo->metadata_json['import']['raw_file'] ?? null;
                $previousRawPath = is_array($previousRawFile) ? ($previousRawFile['path'] ?? null) : null;
                $previousRawDisk = is_array($previousRawFile)
                    ? $this->mediaStorage->diskName($previousRawFile['disk'] ?? null)
                    : null;
                $photo->fill([
                    'status' => 'captured',
                    'original_disk' => $diskName,
                    'original_path' => $storedPath,
                    'rendered_disk' => null,
                    'rendered_path' => null,
                    'captured_at' => now(),
                    'metadata_json' => $metadata,
                ]);
                $photo->save();

                return $photo;
            });
        } catch (Throwable $exception) {
            $this->removeStoredFile($diskName, $storedPath, $exception);
            if ($storedRawPath) {
                $this->removeStoredFile($diskName, $storedRawPath, $exception);
            }

            throw $exception;
        }

        $this->removeReplacedFile($previousDisk, $previousPath, $diskName, $storedPath, $photo, 'original');
        $this->removeReplacedFile($previousRenderedDisk, $previousRenderedPath, null, null, $photo, 'render');
        $this->removeReplacedFile(
            $previousRawDisk,
            $previousRawPath,
            $storedRawPath ? $diskName : null,
            $storedRawPath,
            $photo,
            'RAW original',
        );

        return $photo;
    }

    private function readCameraExif(string $imagePath): array
    {
        if (! function_exists('exif_read_data')) {
            return [];
        }

        $metadata = @exif_read_data($imagePath, null, true, false);
        if (! is_array($metadata)) {
            return [];
        }

        $camera = [
            'make' => $metadata['IFD0']['Make'] ?? null,
            'model' => $metadata['IFD0']['Model'] ?? null,
            'date_time_original' => $metadata['EXIF']['DateTimeOriginal'] ?? null,
        ];

        return array_filter($camera, fn ($value) => is_string($value) && $value !== '');
    }

    public function editPhoto(
        PhotoboothSession $session,
        Photo $photo,
        UploadedFile $editedImage,
        array $editing,
        User $operator,
    ): Photo {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);
        $this->assertPhotoBelongsToSession($photo, $session);

        $image = getimagesize($editedImage->getRealPath());
        $extension = strtolower((string) $editedImage->extension());
        if (
            $image === false
            || ! in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || ! in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)
        ) {
            throw ValidationException::withMessages([
                'edited_image' => 'File hasil edit harus berupa gambar PNG, JPEG, atau WebP yang valid.',
            ]);
        }

        $diskName = $this->mediaStorage->defaultDiskName();
        $disk = Storage::disk($diskName);
        $path = 'photobooth/'.$session->getKey().'/photos/edited/'.Str::uuid().'.'.$extension;
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/photos/edited',
            $editedImage,
            basename($path),
        );
        if (! is_string($storedPath)) {
            throw new RuntimeException('Hasil edit foto gagal disimpan ke penyimpanan.');
        }

        try {
            $previousRenderedPath = null;
            $previousRenderedDisk = null;
            $savedPhoto = DB::transaction(function () use (
                $session,
                $photo,
                $editedImage,
                $editing,
                $operator,
                $image,
                $diskName,
                $storedPath,
                &$previousRenderedPath,
                &$previousRenderedDisk,
            ): Photo {
                $lockedSession = PhotoboothSession::query()
                    ->lockForUpdate()
                    ->findOrFail($session->getKey());
                $this->authorizeOperator($lockedSession, $operator);
                $this->assertCapturing($lockedSession);

                $lockedPhoto = Photo::query()
                    ->where('session_id', $lockedSession->getKey())
                    ->lockForUpdate()
                    ->findOrFail($photo->getKey());
                $this->assertPhotoBelongsToSession($lockedPhoto, $lockedSession);
                abort_unless(
                    $this->mediaStorage->exists(
                        $this->mediaStorage->diskName($lockedPhoto->original_disk),
                        $lockedPhoto->original_path,
                    ),
                    404,
                );
                $previousRenderedPath = $lockedPhoto->rendered_path;
                $previousRenderedDisk = $this->mediaStorage->diskName($lockedPhoto->rendered_disk);
                $lockedPhoto->fill([
                    'rendered_disk' => $diskName,
                    'rendered_path' => $storedPath,
                    'metadata_json' => array_merge($lockedPhoto->metadata_json ?? [], [
                        'editing' => $editing,
                        'edited_image' => [
                            'mime_type' => $image['mime'],
                            'size_bytes' => $editedImage->getSize(),
                            'width' => $image[0],
                            'height' => $image[1],
                        ],
                    ]),
                ]);
                $lockedPhoto->save();

                return $lockedPhoto->fresh();
            });
        } catch (Throwable $exception) {
            $this->removeStoredFile($diskName, $storedPath, $exception);

            throw $exception;
        }

        $this->removeReplacedFile(
            $previousRenderedDisk,
            $previousRenderedPath,
            $diskName,
            $storedPath,
            $savedPhoto,
            'render',
        );

        return $savedPhoto;
    }

    public function revertPhotoEdit(PhotoboothSession $session, Photo $photo, User $operator): Photo
    {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);
        $this->assertPhotoBelongsToSession($photo, $session);

        $previousRenderedPath = null;
        $previousRenderedDisk = null;
        $savedPhoto = DB::transaction(function () use (
            $session,
            $photo,
            $operator,
            &$previousRenderedPath,
            &$previousRenderedDisk,
        ): Photo {
            $lockedSession = PhotoboothSession::query()
                ->lockForUpdate()
                ->findOrFail($session->getKey());
            $this->authorizeOperator($lockedSession, $operator);
            $this->assertCapturing($lockedSession);

            $lockedPhoto = Photo::query()
                ->where('session_id', $lockedSession->getKey())
                ->lockForUpdate()
                ->findOrFail($photo->getKey());
            $previousRenderedPath = $lockedPhoto->rendered_path;
            $previousRenderedDisk = $this->mediaStorage->diskName($lockedPhoto->rendered_disk);
            $metadata = $lockedPhoto->metadata_json ?? [];
            unset($metadata['editing'], $metadata['edited_image']);

            $lockedPhoto->fill([
                'rendered_disk' => null,
                'rendered_path' => null,
                'metadata_json' => $metadata,
            ]);
            $lockedPhoto->save();

            return $lockedPhoto->fresh();
        });

        $this->removeReplacedFile(
            $previousRenderedDisk,
            $previousRenderedPath,
            null,
            null,
            $savedPhoto,
            'render',
        );

        return $savedPhoto;
    }

    private function assertPhotoBelongsToSession(Photo $photo, PhotoboothSession $session): void
    {
        abort_unless((int) $photo->session_id === (int) $session->getKey(), 404);
        if ($photo->status !== 'captured') {
            throw ValidationException::withMessages([
                'photo' => 'Foto ini belum tersedia untuk diedit.',
            ]);
        }
    }

    private function removeReplacedFile(
        ?string $previousDisk,
        ?string $previousPath,
        ?string $currentDisk,
        ?string $currentPath,
        Photo $photo,
        string $kind,
    ): void {
        if (
            ! $previousPath
            || (
                $this->mediaStorage->diskName($previousDisk) === $this->mediaStorage->diskName($currentDisk)
                && $previousPath === $currentPath
            )
        ) {
            return;
        }

        $diskName = $this->mediaStorage->diskName($previousDisk);

        try {
            $disk = Storage::disk($diskName);

            if ($disk->exists($previousPath) && ! $disk->delete($previousPath)) {
                Log::warning('A replaced photobooth file could not be removed from storage.', [
                    'disk' => $diskName,
                    'path' => $previousPath,
                    'photo_id' => $photo->getKey(),
                    'kind' => $kind,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('A replaced photobooth file could not be removed from storage.', [
                'disk' => $diskName,
                'path' => $previousPath,
                'photo_id' => $photo->getKey(),
                'kind' => $kind,
                'exception' => $exception,
            ]);
        }
    }

    public function complete(
        PhotoboothSession $session,
        UploadedFile $composition,
        array $metadata,
        User $operator,
    ): PhotoboothSession {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);

        $photos = $session->photos()->where('status', 'captured')->count();

        if ($photos !== $session->photo_count) {
            throw ValidationException::withMessages([
                'composition' => 'Semua foto harus diambil sebelum hasil dapat disimpan.',
            ]);
        }

        $diskName = $this->mediaStorage->defaultDiskName();
        $disk = Storage::disk($diskName);
        $path = 'photobooth/'.$session->getKey().'/composition/'.Str::uuid().'.png';
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/composition',
            $composition,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Hasil photostrip gagal disimpan ke penyimpanan.');
        }

        try {
            return DB::transaction(function () use ($session, $diskName, $storedPath, $metadata, $operator): PhotoboothSession {
                $lockedSession = PhotoboothSession::query()
                    ->lockForUpdate()
                    ->findOrFail($session->getKey());

                $this->authorizeOperator($lockedSession, $operator);
                $this->assertCapturing($lockedSession);

                if ($lockedSession->photos()->where('status', 'captured')->count() !== $lockedSession->photo_count) {
                    throw ValidationException::withMessages([
                        'composition' => 'Semua foto harus diambil sebelum hasil dapat disimpan.',
                    ]);
                }

                $lockedSession->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'composition_disk' => $diskName,
                    'composition_path' => $storedPath,
                    'metadata_json' => array_merge($lockedSession->metadata_json ?? [], [
                        'composition' => $metadata,
                        'saved_at' => now()->toIso8601String(),
                    ]),
                ]);

                return $lockedSession->fresh(['templateVersion', 'photos']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFile($diskName, $storedPath, $exception);

            throw $exception;
        }
    }

    public function authorizeOperator(PhotoboothSession $session, User $operator): void
    {
        abort_unless($operator->isAdmin() || (int) $session->operator_id === (int) $operator->getKey(), 403);
    }

    private function assertCapturing(PhotoboothSession $session): void
    {
        if ($session->status !== 'capturing' || $session->photo_count === null) {
            throw ValidationException::withMessages([
                'session' => 'Sesi ini tidak lagi menerima foto.',
            ]);
        }
    }

    private function removeStoredFile(string $diskName, string $path, Throwable $cause): void
    {
        try {
            $disk = Storage::disk($diskName);

            if ($disk->exists($path) && ! $disk->delete($path)) {
                Log::critical('Failed to clean up a photobooth upload after a database error.', [
                    'disk' => $diskName,
                    'path' => $path,
                    'exception' => $cause,
                ]);
            }
        } catch (Throwable $cleanupException) {
            Log::critical('Failed to clean up a photobooth upload after a database error.', [
                'disk' => $diskName,
                'path' => $path,
                'exception' => $cleanupException,
                'original_exception' => $cause,
            ]);
        }
    }
}
