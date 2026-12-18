<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ExtractHtmlLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['required', 'in:front,back'],
            'elements' => ['required', 'array'],
            'elements.*.type' => ['required', 'in:container,text,image'],
            'elements.*.tag' => ['required', 'string'],
            'elements.*.text' => ['sometimes', 'string'],
            'elements.*.styles' => ['required', 'array'],
            'elements.*.rect' => ['required', 'array'],
            'elements.*.rect.x' => ['required', 'numeric'],
            'elements.*.rect.y' => ['required', 'numeric'],
            'elements.*.rect.width' => ['required', 'numeric'],
            'elements.*.rect.height' => ['required', 'numeric'],
            'elements.*.assetCode' => ['sometimes', 'string'],
            'elements.*.aspectRatio' => ['sometimes', 'numeric'],
        ];
    }
}
