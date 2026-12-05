<?php

namespace App\Http\Controllers;

use App\Models\StripTemplate;
use App\Models\StripTemplateVersion;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandingPageController extends Controller
{
    public function index(): View
    {
        return view('welcome', [
            'hasTemplatePreview' => $this->activeTemplateVersion() !== null,
        ]);
    }

    public function preview(): StreamedResponse
    {
        $version = $this->activeTemplateVersion();
        abort_unless($version, 404);

        $overlay = $version->design_json['overlay'];

        return Storage::disk('local')->response(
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

    private function activeTemplateVersion(): ?StripTemplateVersion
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
                && ($overlay['disk'] ?? null) === 'local'
                && is_string($overlay['path'] ?? null)
                && Storage::disk('local')->exists($overlay['path'])
            ) {
                return $version;
            }
        }

        return null;
    }
}
