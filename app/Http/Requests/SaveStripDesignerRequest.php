<?php

namespace App\Http\Requests;

use App\Models\StripCategory;
use App\Models\StripTemplate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStripDesignerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof StripTemplate
            ? $this->user()?->can('update', $template) ?? false
            : $this->user()?->can('create', StripTemplate::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $design = json_decode((string) $this->input('design'), true);

        if (is_array($design)) {
            $this->merge($design);
        }
    }

    public function rules(): array
    {
        return [
            'design' => ['required', 'string', 'max:1000000'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', Rule::exists('strip_categories', 'id')],
            'canvas' => ['required', 'array:width,height,resolution,background_color,background_image_asset_id,background_image_token'],
            'canvas.width' => ['required', 'integer', 'between:100,6000'],
            'canvas.height' => ['required', 'integer', 'between:100,6000'],
            'canvas.resolution' => ['required', 'integer', Rule::in([72, 150, 300])],
            'canvas.background_color' => ['required', 'string', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'canvas.background_image_asset_id' => ['nullable', 'integer'],
            'canvas.background_image_token' => ['nullable', 'alpha_dash', 'max:64'],
            'elements' => ['present', 'array', 'max:80'],
            'elements.*' => ['required', 'array:element_type,name,layer_order,asset_id,asset_token,config'],
            'elements.*.element_type' => ['required', Rule::in(['photo_slot', 'text', 'shape', 'frame', 'image'])],
            'elements.*.name' => ['nullable', 'string', 'max:150'],
            'elements.*.layer_order' => ['required', 'integer', 'between:0,1000'],
            'elements.*.asset_id' => ['nullable', 'integer'],
            'elements.*.asset_token' => ['nullable', 'alpha_dash', 'max:64'],
            'elements.*.config' => ['required', 'array:x,y,width,height,rotation,hidden,locked,fill_color,stroke_color,stroke_width,radius,text,font_family,font_size,align,bold,italic,shape'],
            'elements.*.config.x' => ['required', 'numeric', 'between:0,6000'],
            'elements.*.config.y' => ['required', 'numeric', 'between:0,6000'],
            'elements.*.config.width' => ['required', 'numeric', 'between:1,6000'],
            'elements.*.config.height' => ['required', 'numeric', 'between:1,6000'],
            'elements.*.config.rotation' => ['required', 'numeric', 'between:-360,360'],
            'elements.*.config.hidden' => ['required', 'boolean'],
            'elements.*.config.locked' => ['required', 'boolean'],
            'elements.*.config.fill_color' => ['nullable', 'string', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'elements.*.config.stroke_color' => ['nullable', 'string', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'elements.*.config.stroke_width' => ['nullable', 'numeric', 'between:0,100'],
            'elements.*.config.radius' => ['nullable', 'numeric', 'between:0,6000'],
            'elements.*.config.text' => ['nullable', 'string', 'max:1200'],
            'elements.*.config.font_family' => ['nullable', Rule::in(['Arial', 'Georgia', 'Times New Roman', 'Verdana', 'Trebuchet MS', 'Courier New'])],
            'elements.*.config.font_size' => ['nullable', 'integer', 'between:6,300'],
            'elements.*.config.align' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'elements.*.config.bold' => ['nullable', 'boolean'],
            'elements.*.config.italic' => ['nullable', 'boolean'],
            'elements.*.config.shape' => ['nullable', Rule::in(['rectangle', 'ellipse', 'line'])],
            'overlay' => ['required', 'image', 'mimes:png', 'mimetypes:image/png', 'max:20480'],
            'assets' => ['nullable', 'array', 'max:20'],
            'assets.*' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240', 'dimensions:max_width=6000,max_height=6000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $this->all();
            $width = (int) data_get($data, 'canvas.width', 0);
            $height = (int) data_get($data, 'canvas.height', 0);
            $files = $this->file('assets', []);

            if (! $validator->errors()->has('category_id')) {
                $category = StripCategory::query()->find($this->input('category_id'));
                if (! $category?->is_active) {
                    $validator->errors()->add('category_id', 'Pilih kategori yang aktif.');
                }
            }

            $backgroundAssetId = data_get($data, 'canvas.background_image_asset_id');
            $backgroundToken = data_get($data, 'canvas.background_image_token');
            if ($backgroundAssetId !== null && $backgroundToken !== null) {
                $validator->errors()->add('canvas.background_image_token', 'Pilih file baru atau aset tersimpan, bukan keduanya.');
            }
            if ($backgroundToken !== null && ! isset($files[$backgroundToken])) {
                $validator->errors()->add('canvas.background_image_token', 'File background yang dipilih tidak ditemukan.');
            }

            foreach ($data['elements'] ?? [] as $index => $element) {
                $config = $element['config'] ?? [];
                if (
                    isset($config['x'], $config['y'], $config['width'], $config['height'])
                    && ($width < $config['x'] + $config['width'] || $height < $config['y'] + $config['height'])
                ) {
                    $validator->errors()->add(
                        'elements.'.$index.'.config',
                        'Elemen harus berada di dalam batas canvas.',
                    );
                }

                if (($element['element_type'] ?? null) === 'text' && trim((string) ($config['text'] ?? '')) === '') {
                    $validator->errors()->add('elements.'.$index.'.config.text', 'Teks tidak boleh kosong.');
                }

                $assetId = $element['asset_id'] ?? null;
                $assetToken = $element['asset_token'] ?? null;
                if ($assetId !== null && $assetToken !== null) {
                    $validator->errors()->add('elements.'.$index.'.asset_token', 'Pilih aset tersimpan atau file baru, bukan keduanya.');
                }
                if (($element['element_type'] ?? null) === 'image' && $assetId === null && $assetToken === null) {
                    $validator->errors()->add('elements.'.$index.'.asset_token', 'Elemen gambar harus memiliki file.');
                }
                if ($assetToken !== null && ! isset($files[$assetToken])) {
                    $validator->errors()->add('elements.'.$index.'.asset_token', 'File elemen tidak ditemukan.');
                }
            }
        });
    }
}
