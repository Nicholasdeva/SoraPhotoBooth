<?php

namespace App\Http\Requests;

use App\Models\StripCategory;
use App\Models\StripTemplate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStripTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof StripTemplate
            ? $this->user()?->can('update', $template) ?? false
            : $this->user()?->can('create', StripTemplate::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('strip_categories', 'id'),
            ],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'png' => [
                Rule::requiredIf(! $this->route('template')),
                'nullable',
                'file',
                'image',
                'mimes:png',
                'mimetypes:image/png',
                'max:10240',
                'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->has('category_id')) {
                $category = StripCategory::query()->find($this->input('category_id'));
                $template = $this->route('template');
                $existingCategory = $template instanceof StripTemplate
                    && (int) $template->category_id === (int) $this->input('category_id');

                if (! $category?->is_active && ! $existingCategory) {
                    $validator->errors()->add('category_id', 'Pilih kategori yang aktif.');
                }
            }

            if (! $this->boolean('is_active') && $this->boolean('is_default')) {
                $validator->errors()->add('is_default', 'Template default harus dalam keadaan aktif.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'png.required' => 'File PNG wajib dipilih untuk template baru.',
            'png.image' => 'File harus berupa gambar PNG yang valid.',
            'png.mimes' => 'Format template harus PNG.',
            'png.mimetypes' => 'Konten file tidak terdeteksi sebagai gambar PNG.',
            'png.max' => 'Ukuran PNG maksimal 10 MB.',
            'png.dimensions' => 'Dimensi PNG harus antara 100 hingga 6000 piksel pada setiap sisi.',
        ];
    }
}
