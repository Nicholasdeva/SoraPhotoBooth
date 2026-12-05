<?php

namespace App\Http\Requests;

use App\Models\StripCategory;
use Illuminate\Foundation\Http\FormRequest;

class SaveStripCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof StripCategory
            ? $this->user()?->can('update', $category) ?? false
            : $this->user()?->can('create', StripCategory::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
