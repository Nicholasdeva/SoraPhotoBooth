<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\PhotoboothSession;
use App\Models\StripTemplateVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PhotoboothSessionManager
{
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
            || ($overlay['disk'] ?? null) !== 'local'
            || ! is_string($overlay['path'] ?? null)
            || ! Storage::disk('local')->exists($overlay['path'])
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

        $disk = Storage::disk('local');
        $path = 'photobooth/'.$session->getKey().'/photos/'.Str::uuid().'.jpg';
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/photos',
            $image,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Foto gagal disimpan ke penyimpanan lokal.');
        }

        $storedRawPath = null;
        if ($rawFile) {
            $storedRawPath = $disk->putFileAs(
                'photobooth/'.$session->getKey().'/photos/originals',
                $rawFile,
                Str::uuid().'.arw',
            );
            if (! is_string($storedRawPath)) {
                $this->removeStoredFile($storedPath, new RuntimeException('File ARW gagal disimpan.'));

                throw new RuntimeException('File ARW gagal disimpan ke penyimpanan lokal.');
            }
            $metadata['import']['raw_file']['disk'] = 'local';
            $metadata['import']['raw_file']['path'] = $storedRawPath;
        }

        try {
            $previousPath = null;
            $previousRenderedPath = null;
            $previousRawPath = null;
            $photo = DB::transaction(function () use (
                $session,
                $position,
                $operator,
                $storedPath,
                $storedRawPath,
                $metadata,
                &$previousPath,
                &$previousRenderedPath,
                &$previousRawPath,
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
                $previousRenderedPath = $photo->exists ? $photo->rendered_path : null;
                $previousRawPath = $photo->metadata_json['import']['raw_file']['path'] ?? null;
                $photo->fill([
                    'status' => 'captured',
                    'original_disk' => 'local',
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
            $this->removeStoredFile($storedPath, $exception);
            if ($storedRawPath) {
                $this->removeStoredFile($storedRawPath, $exception);
            }

            throw $exception;
        }

        if ($previousPath && $previousPath !== $storedPath && ! $disk->delete($previousPath)) {
            Log::warning('A replaced photobooth original could not be removed from local storage.', [
                'path' => $previousPath,
                'photo_id' => $photo->getKey(),
            ]);
        }
        $this->removeReplacedRender($disk, $previousRenderedPath, $photo);
        if ($previousRawPath && $previousRawPath !== $storedRawPath && $disk->exists($previousRawPath) && ! $disk->delete($previousRawPath)) {
            Log::warning('A replaced photobooth RAW original could not be removed from local storage.', [
                'path' => $previousRawPath,
                'photo_id' => $photo->getKey(),
            ]);
        }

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

        $disk = Storage::disk('local');
        $path = 'photobooth/'.$session->getKey().'/photos/edited/'.Str::uuid().'.'.$extension;
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/photos/edited',
            $editedImage,
            basename($path),
        );
        if (! is_string($storedPath)) {
            throw new RuntimeException('Hasil edit foto gagal disimpan ke penyimpanan lokal.');
        }

        try {
            $previousRenderedPath = null;
            $savedPhoto = DB::transaction(function () use (
                $session,
                $photo,
                $editedImage,
                $editing,
                $operator,
                $image,
                $storedPath,
                &$previousRenderedPath,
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
                    $lockedPhoto->original_disk === 'local'
                        && Storage::disk('local')->exists($lockedPhoto->original_path),
                    404,
                );
                $previousRenderedPath = $lockedPhoto->rendered_path;
                $lockedPhoto->fill([
                    'rendered_disk' => 'local',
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
            $this->removeStoredFile($storedPath, $exception);

            throw $exception;
        }

        $this->removeReplacedRender($disk, $previousRenderedPath, $savedPhoto);

        return $savedPhoto;
    }

    public function revertPhotoEdit(PhotoboothSession $session, Photo $photo, User $operator): Photo
    {
        $this->authorizeOperator($session, $operator);
        $this->assertCapturing($session);
        $this->assertPhotoBelongsToSession($photo, $session);

        $previousRenderedPath = null;
        $savedPhoto = DB::transaction(function () use ($session, $photo, $operator, &$previousRenderedPath): Photo {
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

        $this->removeReplacedRender(Storage::disk('local'), $previousRenderedPath, $savedPhoto);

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

    private function removeReplacedRender(FilesystemAdapter $disk, ?string $path, Photo $photo): void
    {
        if ($path && $path !== $photo->rendered_path && $disk->exists($path) && ! $disk->delete($path)) {
            Log::warning('A replaced photobooth render could not be removed from local storage.', [
                'path' => $path,
                'photo_id' => $photo->getKey(),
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

        $disk = Storage::disk('local');
        $path = 'photobooth/'.$session->getKey().'/composition/'.Str::uuid().'.png';
        $storedPath = $disk->putFileAs(
            'photobooth/'.$session->getKey().'/composition',
            $composition,
            basename($path),
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Hasil photostrip gagal disimpan ke penyimpanan lokal.');
        }

        try {
            return DB::transaction(function () use ($session, $storedPath, $metadata, $operator): PhotoboothSession {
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
                    'composition_disk' => 'local',
                    'composition_path' => $storedPath,
                    'metadata_json' => array_merge($lockedSession->metadata_json ?? [], [
                        'composition' => $metadata,
                        'saved_at' => now()->toIso8601String(),
                    ]),
                ]);

                return $lockedSession->fresh(['templateVersion', 'photos']);
            });
        } catch (Throwable $exception) {
            $this->removeStoredFile($storedPath, $exception);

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

    private function removeStoredFile(string $path, Throwable $cause): void
    {
        try {
            if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                Log::critical('Failed to clean up a photobooth upload after a database error.', [
                    'path' => $path,
                    'exception' => $cause,
                ]);
            }
        } catch (Throwable $cleanupException) {
            Log::critical('Failed to clean up a photobooth upload after a database error.', [
                'path' => $path,
                'exception' => $cleanupException,
                'original_exception' => $cause,
            ]);
        }
    }
}
