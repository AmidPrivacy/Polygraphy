<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SaveLocalDesignRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'layout_json' => ['required', 'array'],
            'title' => ['sometimes', 'string', 'max:200'],
        ];
    }
}
