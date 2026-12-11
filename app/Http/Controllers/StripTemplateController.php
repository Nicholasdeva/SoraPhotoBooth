<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStripTemplateRequest;
use App\Http\Requests\UpdateStripTemplateStatusRequest;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Services\AutomaticPhotoFrameDetector;
use App\Services\MediaStorage;
use App\Services\StripTemplateManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StripTemplateController extends Controller
{
    public function index(Request $request, MediaStorage $mediaStorage): View
    {
        $this->authorize('viewAny', StripTemplate::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', Rule::exists('strip_categories', 'id')],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'archived'])],
            'type' => ['nullable', Rule::in(['png', 'designer'])],
            'sort' => ['nullable', Rule::in(['name', 'created_at', 'updated_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $sort = $filters['sort'] ?? 'updated_at';
        $direction = $filters['direction'] ?? 'desc';
        $query = ($filters['status'] ?? null) === 'archived'
            ? StripTemplate::onlyTrashed()
            : StripTemplate::query();

        $templates = $query
            ->with(['category', 'assets', 'latestVersion'])
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['category_id'] ?? null, fn ($query, int $categoryId) => $query->where('category_id', $categoryId))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('source_type', $type))
            ->when(
                ($filters['status'] ?? null) === 'archived',
                fn ($query) => $query->whereNotNull('deleted_at'),
            )
            ->orderBy($sort, $direction)
            ->orderBy('id', $direction)
            ->paginate(12)
            ->withQueryString();

        $routePrefix = $this->routePrefix($request);

        foreach ($templates as $template) {
            $versionOverlay = $template->latestVersion?->design_json['overlay'] ?? null;
            $asset = is_array($versionOverlay) && is_string($versionOverlay['disk'] ?? null)
                ? (object) $versionOverlay
                : null;
            $asset ??= $template->assets
                ->where('asset_type', 'overlay')
                ->sortByDesc('id')
                ->first();

            $template->setAttribute(
                'preview_url',
                $asset
                    && is_string($asset->disk ?? null)
                    && is_string($asset->path ?? null)
                    && $mediaStorage->exists($asset->disk, $asset->path)
                    ? route($routePrefix.'.templates.preview', $template)
                    : null,
            );
        }

        return view('templates.index', [
            'templates' => $templates,
            'categories' => StripCategory::query()->orderBy('name')->get(),
            'filters' => $filters,
            'routePrefix' => $routePrefix,
        ]);
    }

    public function show(Request $request, StripTemplate $template, MediaStorage $mediaStorage): View
    {
        $this->authorize('view', $template);
        $template->load([
            'category',
            'assets',
            'versions.overlayAsset',
            'versions.photoboothSessions',
        ]);
        $routePrefix = $this->routePrefix($request);
        $currentVersion = $template->versions->first();
        $currentOverlay = $currentVersion?->design_json['overlay'] ?? null;
        $currentPreviewUrl = is_array($currentOverlay)
            && is_string($currentOverlay['disk'] ?? null)
            && is_string($currentOverlay['path'] ?? null)
            && $mediaStorage->exists($currentOverlay['disk'], $currentOverlay['path'])
                ? route($routePrefix.'.templates.versions.preview', [$template, $currentVersion])
                : null;

        if (! $currentPreviewUrl) {
            $fallbackOverlay = $template->assets
                ->where('asset_type', 'overlay')
                ->sortByDesc('id')
                ->first();
            if ($fallbackOverlay && $mediaStorage->exists($fallbackOverlay->disk, $fallbackOverlay->path)) {
                $currentPreviewUrl = route($routePrefix.'.templates.preview', $template);
            }
        }

        return view('templates.show', compact('template', 'currentVersion', 'currentPreviewUrl', 'routePrefix'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', StripTemplate::class);

        return view('templates.form', [
            'template' => null,
            'categories' => StripCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function detectFrames(
        Request $request,
        AutomaticPhotoFrameDetector $detector,
        MediaStorage $mediaStorage,
        ?StripTemplate $template = null,
    ): JsonResponse {
        if ($template) {
            $this->authorize('update', $template);
        }

        if ($template && ! $request->hasFile('png')) {
            $overlay = $template->assets()
                ->where('asset_type', 'overlay')
                ->latest('id')
                ->first();

            if (! $overlay || ! $mediaStorage->exists($overlay->disk, $overlay->path)) {
                throw ValidationException::withMessages([
                    'png' => 'File PNG template ini tidak tersedia.',
                ]);
            }

            $frames = $mediaStorage->withLocalPath(
                $mediaStorage->diskName($overlay->disk),
                $overlay->path,
                fn (string $path): array => $detector->detect(new UploadedFile(
                    $path,
                    basename($overlay->path),
                    $overlay->mime_type,
                    null,
                    true,
                )),
            );
        } else {
            $data = $request->validate([
                'png' => [
                    'required',
                    'file',
                    'image',
                    'mimes:png',
                    'mimetypes:image/png',
                    'max:10240',
                    'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000',
                ],
            ]);
            $frames = $detector->detect($data['png']);
        }

        return response()->json($frames);
    }

    public function store(SaveStripTemplateRequest $request, StripTemplateManager $manager): RedirectResponse
    {
        $manager->create($request->validated(), $request->file('png'), $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.index')
            ->with('status', 'Template PNG berhasil dibuat.');
    }

    public function edit(Request $request, StripTemplate $template): View|RedirectResponse
    {
        $this->authorize('update', $template);

        if ($template->source_type === 'designer') {
            return redirect()->route($this->routePrefix($request).'.templates.designer.edit', $template);
        }

        return view('templates.form', [
            'template' => $template->load(['category', 'assets', 'versions']),
            'categories' => StripCategory::query()
                ->where('is_active', true)
                ->orWhere('id', $template->category_id)
                ->orderBy('name')
                ->get(),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function update(
        SaveStripTemplateRequest $request,
        StripTemplate $template,
        StripTemplateManager $manager,
    ): RedirectResponse {
        $manager->update($template, $request->validated(), $request->file('png'), $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.index')
            ->with('status', 'Informasi template berhasil diperbarui.');
    }

    public function status(
        UpdateStripTemplateStatusRequest $request,
        StripTemplate $template,
        StripTemplateManager $manager,
    ): RedirectResponse {
        $manager->setActive($template, $request->boolean('is_active'), $request->user());

        return back()->with('status', 'Status template berhasil diperbarui.');
    }

    public function makeDefault(Request $request, StripTemplate $template, StripTemplateManager $manager): RedirectResponse
    {
        $this->authorize('update', $template);
        $manager->setDefault($template, $request->user());

        return back()->with('status', 'Template default berhasil diperbarui.');
    }

    public function duplicate(Request $request, StripTemplate $template, StripTemplateManager $manager): RedirectResponse
    {
        $this->authorize('create', StripTemplate::class);
        $copy = $manager->duplicate($template, $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.edit', $copy)
            ->with('status', 'Template berhasil diduplikasi sebagai draft nonaktif.');
    }

    public function destroy(Request $request, StripTemplate $template, StripTemplateManager $manager): RedirectResponse
    {
        $this->authorize('delete', $template);
        $manager->archive($template, $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.index')
            ->with('status', 'Template diarsipkan. File, versi, dan sesi historis tetap tersimpan.');
    }

    public function restore(Request $request, StripTemplate $template, StripTemplateManager $manager): RedirectResponse
    {
        $this->authorize('update', $template);
        $manager->restore($template, $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.index', ['status' => 'inactive'])
            ->with('status', 'Template dipulihkan sebagai nonaktif. Aktifkan kembali setelah siap digunakan.');
    }

    public function restoreVersion(
        Request $request,
        StripTemplate $template,
        StripTemplateVersion $version,
        StripTemplateManager $manager,
    ): RedirectResponse {
        $this->authorize('update', $template);
        $restored = $manager->restoreVersion($template, $version, $request->user());

        return redirect()
            ->route($this->routePrefix($request).'.templates.show', $template)
            ->with('status', 'Versi '.$version->version_number.' dipulihkan sebagai versi baru v'.$restored->version_number.'.');
    }

    public function versionPreview(
        Request $request,
        StripTemplate $template,
        StripTemplateVersion $version,
        MediaStorage $mediaStorage,
    ): StreamedResponse {
        $this->authorize('view', $template);
        abort_unless((int) $version->template_id === (int) $template->getKey(), 404);
        $overlay = $version->design_json['overlay'] ?? null;

        abort_unless(
            is_array($overlay)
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

    public function preview(Request $request, StripTemplate $template, MediaStorage $mediaStorage): StreamedResponse
    {
        $this->authorize('view', $template);

        $version = $template->latestVersion()->first();
        $overlay = $version?->design_json['overlay'] ?? null;

        if (! is_array($overlay) || ! isset($overlay['path'])) {
            $asset = $template->assets()
                ->where('asset_type', 'overlay')
                ->latest('id')
                ->firstOrFail();
            $overlay = ['disk' => $asset->disk, 'path' => $asset->path];
        }

        abort_unless(
            is_string($overlay['disk'] ?? null)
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

    private function routePrefix(Request $request): string
    {
        return $request->user()->isAdmin() ? 'admin' : 'staff';
    }
}
