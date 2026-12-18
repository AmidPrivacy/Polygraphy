<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ResetAiAttemptsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // routes are behind can:admin
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
