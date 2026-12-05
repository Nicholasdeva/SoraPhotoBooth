<?php

namespace App\Http\Requests;

use App\Models\Photo;
use App\Models\PhotoboothSession;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePhotoEditRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $editing = $this->input('editing');
        if (! is_string($editing)) {
            return;
        }

        $decoded = json_decode($editing, true);
        if (is_array($decoded)) {
            $this->merge(['editing' => $decoded]);
        }
    }

    public function authorize(): bool
    {
        $session = $this->route('photoboothSession');
        $photo = $this->route('photo');
        $user = $this->user();

        return $session instanceof PhotoboothSession
            && $photo instanceof Photo
            && (int) $photo->session_id === (int) $session->getKey()
            && $user instanceof User
            && ($user->isAdmin() || (int) $session->operator_id === (int) $user->getKey());
    }

    public function rules(): array
    {
        return [
            'edited_image' => [
                'required',
                'image',
                'mimes:png,jpg,jpeg,webp',
                'mimetypes:image/png,image/jpeg,image/webp',
                'max:30720',
                'dimensions:max_width=6000,max_height=6000',
            ],
            'editing' => [
                'required',
                'array:version,filter,brightness,contrast,saturation,exposure,temperature,sharpness,zoom,offset_x,offset_y,rotation,flip_horizontal',
            ],
            'editing.version' => ['required', 'integer', Rule::in([1])],
            'editing.filter' => ['required', Rule::in(['original', 'natural', 'warm', 'cool', 'vintage', 'bw', 'soft', 'vivid'])],
            'editing.brightness' => ['required', 'numeric', 'between:-100,100'],
            'editing.contrast' => ['required', 'numeric', 'between:-100,100'],
            'editing.saturation' => ['required', 'numeric', 'between:-100,100'],
            'editing.exposure' => ['required', 'numeric', 'between:-100,100'],
            'editing.temperature' => ['required', 'numeric', 'between:-100,100'],
            'editing.sharpness' => ['required', 'numeric', 'between:0,100'],
            'editing.zoom' => ['required', 'numeric', 'between:1,3'],
            'editing.offset_x' => ['required', 'numeric', 'between:-100,100'],
            'editing.offset_y' => ['required', 'numeric', 'between:-100,100'],
            'editing.rotation' => ['required', 'integer', Rule::in([0, 90, 180, 270])],
            'editing.flip_horizontal' => ['required', 'boolean'],
        ];
    }
}
