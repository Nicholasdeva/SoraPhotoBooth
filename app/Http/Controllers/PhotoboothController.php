<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePhotoEditRequest;
use App\Models\Photo;
use App\Models\PhotoboothSession;
use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Services\MediaStorage;
use App\Services\PhotoboothSessionManager;
use App\Services\PhotoboothSessionDeletionService;
use App\Services\PhotoboothSessionFileCleanupException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PhotoboothController extends Controller
{
    public function index(MediaStorage $mediaStorage): View
    {
        $templates = StripTemplate::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->with(['category', 'versions'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (StripTemplate $template) use ($mediaStorage): ?array {
                $version = $template->versions->sortByDesc('version_number')->first();
                $overlay = $version?->design_json['overlay'] ?? null;

                if (
                    ! $version
                    || ! is_array($overlay)
                    || ! is_string($overlay['disk'] ?? null)
                    || ! is_string($overlay['path'] ?? null)
                    || ! $mediaStorage->exists($overlay['disk'], $overlay['path'])
                ) {
                    return null;
                }

                return [
                    'id' => $template->getKey(),
                    'versionId' => $version->getKey(),
                    'version' => $version->version_number,
                    'name' => $version->name_snapshot,
                    'category' => $version->category_name_snapshot,
                    'overlayUrl' => route('photobooth.templates.overlay', $version),
                    'overlayWidth' => $overlay['width'] ?? null,
                    'overlayHeight' => $overlay['height'] ?? null,
                    'design' => $version->design_json,
                    'isDefault' => $template->is_default,
                ];
            })
            ->filter()
            ->values();

        return view('photobooth.index', compact('templates'));
    }

    public function history(Request $request): View
    {
        $sessions = PhotoboothSession::query()
            ->with('templateVersion:id,template_id,version_number,name_snapshot')
            ->when(
                ! $request->user()->isAdmin(),
                fn ($query) => $query->where('operator_id', $request->user()->getKey()),
            )
            ->latest()
            ->paginate(15);

        return view('photobooth.history', compact('sessions'));
    }

    public function destroySession(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionDeletionService $deletionService,
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        try {
            $deletionService->delete($photoboothSession);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (PhotoboothSessionFileCleanupException $exception) {
            Log::error('Photobooth session file cleanup failed after database deletion.', [
                'session_id' => $photoboothSession->getKey(),
                'exception' => $exception,
            ]);

            return redirect()->route('admin.sessions.index')
                ->withErrors(['session' => 'Sesi sudah dihapus dari database, tetapi sebagian file gagal dibersihkan. Hubungi administrator.']);
        } catch (Throwable $exception) {
            Log::error('Photobooth session deletion failed.', [
                'session_id' => $photoboothSession->getKey(),
                'exception' => $exception,
            ]);

            return redirect()->route('admin.sessions.index')
                ->withErrors(['session' => 'Penghapusan sesi gagal. Tidak ada file sesi yang dihapus. Coba lagi atau hubungi administrator.']);
        }

        return redirect()->route('admin.sessions.index')->with('status', 'Sesi photobooth berhasil dihapus.');
    }

    public function show(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): View {
        $manager->authorizeOperator($photoboothSession, $request->user());
        $photoboothSession->load(['templateVersion', 'operator', 'photos']);
        $downloadToken = $photoboothSession->status === 'completed'
            && $photoboothSession->composition_path
            && $mediaStorage->exists(
                $mediaStorage->diskName($photoboothSession->composition_disk),
                $photoboothSession->composition_path,
            )
            ? $this->downloadTokenFor($photoboothSession)
            : null;

        return view('photobooth.show', [
            'session' => $photoboothSession,
            'publicDownloadUrl' => $downloadToken
                ? $this->configuredPublicUrl('shared.sessions.show', [
                    'photoboothSession' => $photoboothSession,
                    'token' => $downloadToken,
                ])
                : null,
        ]);
    }

    public function start(Request $request, PhotoboothSessionManager $manager): JsonResponse
    {
        $data = $request->validate([
            'template_version_id' => ['required', 'integer', Rule::exists('strip_template_versions', 'id')],
            'photo_count' => ['required', 'integer', 'between:3,6'],
            'countdown_seconds' => ['required', 'integer', Rule::in([3, 5, 10])],
            'mirror_enabled' => ['sometimes', 'boolean'],
        ]);

        $session = $manager->start($data, $request->user());

        return response()->json([
            'id' => $session->getKey(),
            'photo_count' => $session->photo_count,
            'countdown_seconds' => $session->countdown_seconds,
            'mirror_enabled' => (bool) ($session->metadata_json['mirror_enabled'] ?? false),
            'status' => $session->status,
            'url' => route('photobooth.sessions.show', $session),
            'photos_url' => route('photobooth.sessions.photos.store', $session),
            'complete_url' => route('photobooth.sessions.complete', $session),
        ], 201);
    }

    public function storePhoto(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
    ): JsonResponse {
        $manager->authorizeOperator($photoboothSession, $request->user());

        $data = $request->validate([
            'position' => ['required', 'integer', 'min:1', 'max:6'],
            'mirror_enabled' => ['sometimes', 'boolean'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg', 'mimetypes:image/jpeg', 'max:12288'],
        ]);

        $photo = $manager->storePhoto(
            $photoboothSession,
            (int) $data['position'],
            $data['photo'],
            $request->user(),
            (bool) ($data['mirror_enabled'] ?? false),
        );

        return response()->json([
            'id' => $photo->getKey(),
            'position' => $photo->position,
            'status' => $photo->status,
            'mirror_enabled' => (bool) ($photo->metadata_json['mirror_enabled'] ?? false),
            'captured_at' => $photo->captured_at?->toIso8601String(),
            'edit_url' => route('photobooth.sessions.photos.edit', [$photoboothSession, $photo]),
            'revert_url' => route('photobooth.sessions.photos.revert', [$photoboothSession, $photo]),
            'original_url' => route('photobooth.photos.show', $photo),
            'rendered_url' => $photo->rendered_path
                ? route('photobooth.photos.rendered', $photo)
                : null,
        ]);
    }

    public function editPhoto(
        SavePhotoEditRequest $request,
        PhotoboothSession $photoboothSession,
        Photo $photo,
        PhotoboothSessionManager $manager,
    ): JsonResponse {
        $photo = $manager->editPhoto(
            $photoboothSession,
            $photo,
            $request->file('edited_image'),
            $request->validated('editing'),
            $request->user(),
        );

        return response()->json([
            'id' => $photo->getKey(),
            'rendered_url' => route('photobooth.photos.rendered', $photo),
            'editing' => $photo->metadata_json['editing'],
        ]);
    }

    public function revertPhotoEdit(
        Request $request,
        PhotoboothSession $photoboothSession,
        Photo $photo,
        PhotoboothSessionManager $manager,
    ): JsonResponse {
        $photo = $manager->revertPhotoEdit($photoboothSession, $photo, $request->user());

        return response()->json([
            'id' => $photo->getKey(),
            'rendered_url' => null,
            'editing' => null,
        ]);
    }

    public function complete(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
    ): JsonResponse {
        $data = $request->validate([
            'composition' => ['required', 'image', 'mimes:png', 'mimetypes:image/png', 'max:20480'],
            'metadata' => ['required', 'array:width,height,layout,source'],
            'metadata.width' => ['required', 'integer', 'min:1', 'max:6000'],
            'metadata.height' => ['required', 'integer', 'min:1', 'max:6000'],
            'metadata.layout' => ['required', 'string', 'max:50'],
            'metadata.source' => ['required', Rule::in(['html-canvas'])],
        ]);

        $session = $manager->complete(
            $photoboothSession,
            $data['composition'],
            $data['metadata'],
            $request->user(),
        );
        return response()->json([
            'id' => $session->getKey(),
            'status' => $session->status,
            'preview_url' => route('photobooth.sessions.preview', $session),
            'download_url' => route('photobooth.sessions.download', $session),
            'result_url' => route('photobooth.sessions.show', $session),
        ]);
    }

    public function overlay(StripTemplateVersion $version, MediaStorage $mediaStorage): StreamedResponse
    {
        $version->load('template');
        $overlay = $version->design_json['overlay'] ?? null;

        abort_unless(
            $version->template
                && is_array($overlay)
                && is_string($overlay['disk'] ?? null)
                && is_string($overlay['path'] ?? null)
                && $mediaStorage->exists($overlay['disk'], $overlay['path']),
            404,
        );

        return Storage::disk($mediaStorage->diskName($overlay['disk']))->response(
            $overlay['path'],
            basename($overlay['path']),
            [
                'Content-Type' => 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    public function photo(
        Request $request,
        Photo $photo,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $photo->load('session');
        $manager->authorizeOperator($photo->session, $request->user());
        $disk = $mediaStorage->diskName($photo->original_disk);
        abort_unless($mediaStorage->exists($disk, $photo->original_path), 404);

        return Storage::disk($disk)->response(
            $photo->original_path,
            basename($photo->original_path),
            [
                'Content-Type' => $photo->metadata_json['mime_type'] ?? 'image/jpeg',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    public function renderedPhoto(
        Request $request,
        Photo $photo,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $photo->load('session');
        $manager->authorizeOperator($photo->session, $request->user());
        abort_unless(
            $mediaStorage->exists(
                $mediaStorage->diskName($photo->rendered_disk),
                $photo->rendered_path,
            ),
            404,
        );

        return Storage::disk($mediaStorage->diskName($photo->rendered_disk))->response(
            $photo->rendered_path,
            basename($photo->rendered_path),
            [
                'Content-Type' => $photo->metadata_json['edited_image']['mime_type'] ?? 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    public function preview(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $manager->authorizeOperator($photoboothSession, $request->user());
        abort_unless(
            $photoboothSession->status === 'completed'
                && $mediaStorage->exists(
                    $mediaStorage->diskName($photoboothSession->composition_disk),
                    $photoboothSession->composition_path,
                ),
            404,
        );

        return Storage::disk($mediaStorage->diskName($photoboothSession->composition_disk))->response(
            $photoboothSession->composition_path,
            basename($photoboothSession->composition_path),
            [
                'Content-Type' => 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    public function download(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $manager->authorizeOperator($photoboothSession, $request->user());
        $this->assertCompositionAvailable($photoboothSession, $mediaStorage);

        $name = Str::slug(
            $photoboothSession->templateVersion?->name_snapshot ?? 'photostrip',
        );

        return Storage::disk($mediaStorage->diskName($photoboothSession->composition_disk))->response(
            $photoboothSession->composition_path,
            $name.'-'.$photoboothSession->getKey().'.png',
            [
                'Content-Type' => 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'attachment',
        );
    }

    public function publicDownload(
        PhotoboothSession $photoboothSession,
        string $token,
        MediaStorage $mediaStorage,
    ): View {
        $this->authorizePublicDownload($photoboothSession, $token, $mediaStorage);
        $photoboothSession->load(['templateVersion', 'photos']);
        $photos = $photoboothSession->photos->map(function (Photo $photo) use ($photoboothSession, $token, $mediaStorage): array {
            $asset = $this->photoAsset($photo, $mediaStorage);

            return [
                'position' => $photo->position,
                'previewUrl' => route('shared.sessions.photos.show', [
                    'photoboothSession' => $photoboothSession,
                    'token' => $token,
                    'photo' => $photo,
                ]),
                'downloadUrl' => route('shared.sessions.photos.show', [
                    'photoboothSession' => $photoboothSession,
                    'token' => $token,
                    'photo' => $photo,
                    'download' => 1,
                ]),
                'mimeType' => $asset['mimeType'],
            ];
        });

        return view('photobooth.public-download', [
            'session' => $photoboothSession,
            'photos' => $photos,
            'compositionUrl' => route('shared.sessions.composition', [
                'photoboothSession' => $photoboothSession,
                'token' => $token,
            ]),
            'archiveUrl' => route('shared.sessions.archive', [
                'photoboothSession' => $photoboothSession,
                'token' => $token,
            ]),
            'archiveAvailable' => class_exists(\ZipArchive::class),
        ]);
    }

    public function publicComposition(
        Request $request,
        PhotoboothSession $photoboothSession,
        string $token,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $this->authorizePublicDownload($photoboothSession, $token, $mediaStorage);

        return Storage::disk($mediaStorage->diskName($photoboothSession->composition_disk))->response(
            $photoboothSession->composition_path,
            'photostrip-'.$photoboothSession->getKey().'.png',
            [
                'Content-Type' => 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    public function publicPhoto(
        Request $request,
        PhotoboothSession $photoboothSession,
        string $token,
        Photo $photo,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $this->authorizePublicDownload($photoboothSession, $token, $mediaStorage);
        abort_unless((int) $photo->session_id === (int) $photoboothSession->getKey(), 404);
        $asset = $this->photoAsset($photo, $mediaStorage);

        return Storage::disk($asset['disk'])->response(
            $asset['path'],
            'photo-'.str_pad((string) $photo->position, 2, '0', STR_PAD_LEFT).'.'.$asset['extension'],
            [
                'Content-Type' => $asset['mimeType'],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    public function publicArchive(
        PhotoboothSession $photoboothSession,
        string $token,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $this->authorizePublicDownload($photoboothSession, $token, $mediaStorage);
        abort_unless(class_exists(\ZipArchive::class), 501, 'ZIP download is not available on this server.');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sora-session-');
        if ($temporaryPath === false) {
            throw new RuntimeException('A temporary archive file could not be created.');
        }

        $zip = new \ZipArchive;
        if ($zip->open($temporaryPath, \ZipArchive::OVERWRITE) !== true) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('A failed session archive temporary file could not be removed.', ['path' => $temporaryPath]);
            }

            throw new RuntimeException('The session ZIP archive could not be opened.');
        }

        try {
            $photos = $photoboothSession->photos()->orderBy('position')->get();
            foreach ($photos as $photo) {
                $asset = $this->photoAsset($photo, $mediaStorage);
                $contents = Storage::disk($asset['disk'])->get($asset['path']);
                $filename = 'photos/photo-'.str_pad((string) $photo->position, 2, '0', STR_PAD_LEFT).'.'.$asset['extension'];

                if (! $zip->addFromString($filename, $contents)) {
                    throw new RuntimeException('A session photo could not be added to the ZIP archive.');
                }
            }

            $composition = Storage::disk($mediaStorage->diskName($photoboothSession->composition_disk))
                ->get($photoboothSession->composition_path);
            if (! $zip->addFromString('photostrip.png', $composition) || ! $zip->close()) {
                throw new RuntimeException('The session ZIP archive could not be finalized.');
            }
        } catch (Throwable $exception) {
            $zip->close();
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('A failed session archive temporary file could not be removed.', ['path' => $temporaryPath]);
            }

            throw $exception;
        }

        $name = Str::slug($photoboothSession->templateVersion?->name_snapshot ?? 'photobooth')
            .'-'.$photoboothSession->getKey().'.zip';

        return response()->streamDownload(function () use ($temporaryPath): void {
            $handle = fopen($temporaryPath, 'rb');
            if (! is_resource($handle)) {
                throw new RuntimeException('The session ZIP archive could not be opened for download.');
            }

            try {
                if (fpassthru($handle) === false) {
                    throw new RuntimeException('The session ZIP archive could not be streamed.');
                }
            } finally {
                fclose($handle);
                if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                    Log::warning('A session archive temporary file could not be removed.', ['path' => $temporaryPath]);
                }
            }
        }, $name, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function downloadTokenFor(PhotoboothSession $session): string
    {
        return DB::transaction(function () use ($session): string {
            $lockedSession = PhotoboothSession::query()->lockForUpdate()->findOrFail($session->getKey());
            $metadata = $lockedSession->metadata_json ?? [];
            $token = $metadata['public_download_token'] ?? null;

            if (! is_string($token) || ! preg_match('/\A[a-zA-Z0-9]{64}\z/', $token)) {
                $token = Str::random(64);
                $metadata['public_download_token'] = $token;
                $lockedSession->update(['metadata_json' => $metadata]);
            }

            return $token;
        });
    }

    private function configuredPublicUrl(string $routeName, array $parameters): ?string
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $parts = parse_url($baseUrl);
        $host = is_array($parts) ? trim(strtolower($parts['host'] ?? ''), '[]') : '';

        if (
            ! is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || $host === ''
            || str_starts_with($host, '127.')
            || in_array($host, ['localhost', '::1'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }

        return $baseUrl.route($routeName, $parameters, false);
    }

    private function authorizePublicDownload(
        PhotoboothSession $session,
        string $token,
        MediaStorage $mediaStorage,
    ): void {
        $expectedToken = $session->metadata_json['public_download_token'] ?? null;
        abort_unless(
            is_string($expectedToken)
                && strlen($expectedToken) === 64
                && strlen($token) === 64
                && hash_equals($expectedToken, $token),
            404,
        );
        $this->assertCompositionAvailable($session, $mediaStorage);
    }

    private function assertCompositionAvailable(
        PhotoboothSession $session,
        MediaStorage $mediaStorage,
    ): void {
        abort_unless(
            $session->status === 'completed'
                && $mediaStorage->exists(
                    $mediaStorage->diskName($session->composition_disk),
                    $session->composition_path,
                ),
            404,
        );
    }

    private function photoAsset(Photo $photo, MediaStorage $mediaStorage): array
    {
        $isRendered = is_string($photo->rendered_path)
            && $photo->rendered_path !== ''
            && $mediaStorage->exists($photo->rendered_disk, $photo->rendered_path);
        $disk = $mediaStorage->diskName($isRendered ? $photo->rendered_disk : $photo->original_disk);
        $path = $isRendered ? $photo->rendered_path : $photo->original_path;
        abort_unless($photo->status === 'captured' && $mediaStorage->exists($disk, $path), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';

        return [
            'disk' => $disk,
            'path' => $path,
            'extension' => $extension,
            'mimeType' => $isRendered
                ? ($photo->metadata_json['edited_image']['mime_type'] ?? 'image/png')
                : ($photo->metadata_json['mime_type'] ?? 'image/jpeg'),
        ];
    }
}
