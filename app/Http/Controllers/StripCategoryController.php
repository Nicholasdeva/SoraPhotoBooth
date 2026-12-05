<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStripCategoryRequest;
use App\Models\StripCategory;
use App\Services\StripCategoryManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StripCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', StripCategory::class);

        return view('categories.index', [
            'categories' => StripCategory::query()
                ->withCount(['templates as templates_count' => fn ($query) => $query->withTrashed()])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(15),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', StripCategory::class);

        return view('categories.form', [
            'category' => null,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function store(SaveStripCategoryRequest $request, StripCategoryManager $manager): RedirectResponse
    {
        $manager->create($request->validated());

        return redirect()
            ->route($this->routePrefix($request).'.categories.index')
            ->with('status', 'Kategori berhasil dibuat.');
    }

    public function edit(Request $request, StripCategory $category): View
    {
        $this->authorize('update', $category);

        return view('categories.form', [
            'category' => $category,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function update(
        SaveStripCategoryRequest $request,
        StripCategory $category,
        StripCategoryManager $manager,
    ): RedirectResponse {
        $manager->update($category, $request->validated());

        return redirect()
            ->route($this->routePrefix($request).'.categories.index')
            ->with('status', 'Kategori berhasil diperbarui.');
    }

    public function destroy(
        Request $request,
        StripCategory $category,
        StripCategoryManager $manager,
    ): RedirectResponse {
        $this->authorize('delete', $category);
        $manager->delete($category);

        return redirect()
            ->route($this->routePrefix($request).'.categories.index')
            ->with('status', 'Kategori berhasil dihapus.');
    }

    private function routePrefix(Request $request): string
    {
        return $request->user()->isAdmin() ? 'admin' : 'staff';
    }
}
