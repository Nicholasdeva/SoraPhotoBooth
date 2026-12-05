<?php

namespace App\Http\Requests;

use App\Models\StripTemplate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStripTemplateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof StripTemplate
            && ($this->user()?->can('update', $template) ?? false);
    }

    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
        ];
    }
}
