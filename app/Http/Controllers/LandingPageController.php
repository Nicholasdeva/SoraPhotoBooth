<?php

namespace App\Http\Controllers;

use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use App\Services\MediaStorage;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandingPageController extends Controller
{
    public function index(MediaStorage $mediaStorage): View
    {
        return view('welcome', [
            'hasTemplatePreview' => $this->activeTemplateVersion($mediaStorage) !== null,
        ]);
    }

    public function preview(MediaStorage $mediaStorage): StreamedResponse
    {
        $version = $this->activeTemplateVersion($mediaStorage);
        abort_unless($version, 404);

        $overlay = $version->design_json['overlay'];
        $disk = $mediaStorage->diskName($overlay['disk']);

        return Storage::disk($disk)->response(
            $overlay['path'],
            basename($overlay['path']),
            [
                'Content-Type' => 'image/png',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=300',
            ],
            'inline',
        );
    }

    private function activeTemplateVersion(MediaStorage $mediaStorage): ?StripTemplateVersion
    {
        $templates = StripTemplate::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->with(['versions'])
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->get();

        foreach ($templates as $template) {
            $version = $template->versions->sortByDesc('version_number')->first();
            $overlay = $version?->design_json['overlay'] ?? null;

            if (
                $version
                && is_array($overlay)
                && is_string($overlay['disk'] ?? null)
                && is_string($overlay['path'] ?? null)
                && $mediaStorage->exists($overlay['disk'], $overlay['path'])
            ) {
                return $version;
            }
        }

        return null;
    }
}
