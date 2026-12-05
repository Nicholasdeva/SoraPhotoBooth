<?php

namespace App\Http\Requests;

use App\Models\StripCategory;
use App\Models\StripTemplate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStripTemplateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $slots = $this->input('photo_slots');

        if (is_string($slots)) {
            $decoded = json_decode($slots, true);
            if (is_array($decoded)) {
                $this->merge(['photo_slots' => $decoded]);
            }
        }
    }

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
            'photo_slots' => ['sometimes', 'array', 'max:12'],
            'photo_slots.*' => ['required', 'array:x,y,width,height'],
            'photo_slots.*.x' => ['required', 'numeric', 'between:0,1'],
            'photo_slots.*.y' => ['required', 'numeric', 'between:0,1'],
            'photo_slots.*.width' => ['required', 'numeric', 'gt:0', 'lte:1'],
            'photo_slots.*.height' => ['required', 'numeric', 'gt:0', 'lte:1'],
            'photo_slots_confirmed' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $slots = $this->input('photo_slots', []);
            if (! is_array($slots)) {
                $slots = [];
            }
            $confirmed = $this->boolean('photo_slots_confirmed');
            $isNewTemplate = ! $this->route('template');

            if (($isNewTemplate || $this->hasFile('png')) && ! $confirmed) {
                $validator->errors()->add(
                    'photo_slots_confirmed',
                    'Tinjau dan konfirmasi konfigurasi frame sebelum menyimpan PNG.',
                );
            }

            if (($isNewTemplate || $this->hasFile('png') || $confirmed) && count($slots) === 0) {
                $validator->errors()->add(
                    'photo_slots',
                    'Tambahkan minimal satu frame foto sebelum menyimpan konfigurasi.',
                );
            }

            foreach ($slots as $index => $slot) {
                if (! is_array($slot) || ! isset($slot['x'], $slot['y'], $slot['width'], $slot['height'])) {
                    continue;
                }

                if ((float) $slot['x'] + (float) $slot['width'] > 1.000001) {
                    $validator->errors()->add('photo_slots.'.$index.'.width', 'Frame harus tetap berada di dalam lebar template.');
                }

                if ((float) $slot['y'] + (float) $slot['height'] > 1.000001) {
                    $validator->errors()->add('photo_slots.'.$index.'.height', 'Frame harus tetap berada di dalam tinggi template.');
                }
            }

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
