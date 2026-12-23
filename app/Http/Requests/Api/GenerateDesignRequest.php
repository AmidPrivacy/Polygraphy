<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateDesignRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'design_id' => ['nullable', 'integer'],
            'product_id' => [
                'required_without:design_id', 'nullable', 'integer',
                Rule::exists('products', 'id')->where('is_active', true),
            ],
            'prompt' => ['required_without:content.headline', 'nullable', 'string', 'min:3', 'max:1000'],
            'style' => ['nullable', 'string', 'max:200'],
            'language' => ['nullable', 'in:az,en,ru,tr'],
            'content' => ['nullable', 'array'],
            'content.headline' => ['nullable', 'string', 'max:120'],
            'content.subheadline' => ['nullable', 'string', 'max:200'],
            'content.cta' => ['nullable', 'string', 'max:80'],
            'content.contacts' => ['nullable', 'array', 'max:8'],
            'content.contacts.*' => ['nullable', 'string', 'max:160'],
            'sides' => ['nullable', 'in:single,double'],
            'model' => ['nullable', 'in:haiku,sonnet,opus'], // ✅ AI model selection
            'asset_codes' => ['nullable', 'array', 'max:10'],
            'asset_codes.*' => ['string', 'max:32', 'distinct'],
        ];
    }
}
