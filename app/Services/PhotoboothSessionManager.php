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

        try {
            $previousPath = null;
            $photo = DB::transaction(function () use ($session, $position, $image, $operator, $storedPath, &$previousPath): Photo {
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

                $photo = Photo::query()->firstOrNew([
                    'session_id' => $lockedSession->getKey(),
                    'position' => $position,
                ]);
                $previousPath = $photo->exists ? $photo->original_path : null;
                $photo->fill([
                    'status' => 'captured',
                    'original_disk' => 'local',
                    'original_path' => $storedPath,
                    'captured_at' => now(),
                    'metadata_json' => [
                        'source' => 'browser-media-preview',
                        'mime_type' => $image->getMimeType(),
                        'size_bytes' => $image->getSize(),
                    ],
                ]);
                $photo->save();

                return $photo;
            });
        } catch (Throwable $exception) {
            $this->removeStoredFile($storedPath, $exception);

            throw $exception;
        }

        if ($previousPath && $previousPath !== $storedPath && ! $disk->delete($previousPath)) {
            Log::warning('A replaced photobooth original could not be removed from local storage.', [
                'path' => $previousPath,
                'photo_id' => $photo->getKey(),
            ]);
        }

        return $photo;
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
