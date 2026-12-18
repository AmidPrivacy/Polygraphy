<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentMethod;
use App\Http\Middleware\ResolveSessionToken;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Only the visitor's own designs; others look like they don't exist.
            'design_id' => ['required', 'integer', Rule::exists('designs', 'id')->where('session_token', ResolveSessionToken::of($this))],
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('is_active', true)],
            'share_as_template' => ['sometimes', 'boolean'],

            'customer_name' => ['required', 'string', 'max:180'],
            'customer_phone' => ['required', 'string', 'max:50', 'regex:/^\+?[0-9 ()\-]{7,20}$/'],
            'customer_email' => ['nullable', 'email', 'max:180'],
            'delivery_address' => ['required', 'string', 'max:2000'],
            'delivery_note' => ['nullable', 'string', 'max:1000'],

            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            // e.g. the card holder's name or last digits for a card-to-card transfer.
            'payment_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
