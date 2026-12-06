<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePhotoEditRequest;
use App\Models\Photo;
use App\Models\PhotoboothSession;
use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Services\MediaStorage;
use App\Services\PhotoboothSessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function show(Request $request, PhotoboothSession $photoboothSession, PhotoboothSessionManager $manager): View
    {
        $manager->authorizeOperator($photoboothSession, $request->user());

        return view('photobooth.show', [
            'session' => $photoboothSession->load(['templateVersion', 'operator', 'photos']),
        ]);
    }

    public function start(Request $request, PhotoboothSessionManager $manager): JsonResponse
    {
        $data = $request->validate([
            'template_version_id' => ['required', 'integer', Rule::exists('strip_template_versions', 'id')],
            'photo_count' => ['required', 'integer', 'between:3,6'],
            'countdown_seconds' => ['required', 'integer', Rule::in([3, 5, 10])],
        ]);

        $session = $manager->start($data, $request->user());

        return response()->json([
            'id' => $session->getKey(),
            'photo_count' => $session->photo_count,
            'countdown_seconds' => $session->countdown_seconds,
            'status' => $session->status,
            'url' => route('photobooth.sessions.show', $session),
            'photos_url' => route('photobooth.sessions.photos.store', $session),
            'import_url' => route('photobooth.sessions.photos.import', $session),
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
            'photo' => ['required', 'image', 'mimes:jpg,jpeg', 'mimetypes:image/jpeg', 'max:12288'],
        ]);

        $photo = $manager->storePhoto(
            $photoboothSession,
            (int) $data['position'],
            $data['photo'],
            $request->user(),
        );

        return response()->json([
            'id' => $photo->getKey(),
            'position' => $photo->position,
            'status' => $photo->status,
            'captured_at' => $photo->captured_at?->toIso8601String(),
            'edit_url' => route('photobooth.sessions.photos.edit', [$photoboothSession, $photo]),
            'revert_url' => route('photobooth.sessions.photos.revert', [$photoboothSession, $photo]),
            'original_url' => route('photobooth.photos.show', $photo),
            'rendered_url' => $photo->rendered_path
                ? route('photobooth.photos.rendered', $photo)
                : null,
        ]);
    }

    public function importPhoto(
        Request $request,
        PhotoboothSession $photoboothSession,
        PhotoboothSessionManager $manager,
    ): JsonResponse {
        $manager->authorizeOperator($photoboothSession, $request->user());

        $data = $request->validate([
            'position' => ['required', 'integer', 'min:1', 'max:6'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg', 'mimetypes:image/jpeg', 'max:12288'],
            'raw_file' => ['nullable', 'file', 'extensions:arw', 'max:102400'],
        ]);

        $photo = $manager->importOriginalPhoto(
            $photoboothSession,
            (int) $data['position'],
            $data['photo'],
            $data['raw_file'] ?? null,
            $request->user(),
        );

        return response()->json([
            'id' => $photo->getKey(),
            'position' => $photo->position,
            'status' => $photo->status,
            'captured_at' => $photo->captured_at?->toIso8601String(),
            'edit_url' => route('photobooth.sessions.photos.edit', [$photoboothSession, $photo]),
            'revert_url' => route('photobooth.sessions.photos.revert', [$photoboothSession, $photo]),
            'original_url' => route('photobooth.photos.show', $photo),
            'raw_url' => isset($photo->metadata_json['import']['raw_file'])
                ? route('photobooth.photos.raw', $photo)
                : null,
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

    public function rawPhoto(
        Request $request,
        Photo $photo,
        PhotoboothSessionManager $manager,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $photo->load('session');
        $manager->authorizeOperator($photo->session, $request->user());
        $rawFile = $photo->metadata_json['import']['raw_file'] ?? null;

        abort_unless(
            is_array($rawFile)
                && is_string($rawFile['path'] ?? null)
                && (! isset($rawFile['disk']) || is_string($rawFile['disk']))
                && $mediaStorage->exists($rawFile['disk'] ?? null, $rawFile['path']),
            404,
        );

        return Storage::disk($mediaStorage->diskName($rawFile['disk'] ?? null))->response(
            $rawFile['path'],
            'photo-'.$photo->getKey().'.arw',
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'attachment',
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
        abort_unless(
            $photoboothSession->status === 'completed'
                && $mediaStorage->exists(
                    $mediaStorage->diskName($photoboothSession->composition_disk),
                    $photoboothSession->composition_path,
                ),
            404,
        );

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
}
