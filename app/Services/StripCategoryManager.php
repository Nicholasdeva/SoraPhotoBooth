<?php

namespace App\Services;

use App\Models\StripCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StripCategoryManager
{
    public function create(array $data): StripCategory
    {
        return DB::transaction(function () use ($data): StripCategory {
            return StripCategory::query()->create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
                'sort_order' => $data['sort_order'],
            ]);
        });
    }

    public function update(StripCategory $category, array $data): StripCategory
    {
        return DB::transaction(function () use ($category, $data): StripCategory {
            $category = StripCategory::query()
                ->lockForUpdate()
                ->findOrFail($category->getKey());

            $category->fill([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name'], $category->getKey()),
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
                'sort_order' => $data['sort_order'],
            ]);
            $category->save();

            return $category;
        });
    }

    public function delete(StripCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $category = StripCategory::query()
                ->lockForUpdate()
                ->findOrFail($category->getKey());

            if ($category->templates()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori tidak dapat dihapus karena masih digunakan oleh template.',
                ]);
            }

            $category->delete();
        });
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($name) ?: 'kategori', 120, '');
        $slug = $base;
        $suffix = 2;

        while (StripCategory::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '<>', $ignoreId))
            ->exists()) {
            $ending = '-'.$suffix++;
            $slug = Str::substr($base, 0, 120 - Str::length($ending)).$ending;
        }

        return $slug;
    }
}
