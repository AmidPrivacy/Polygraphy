<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AddAiAttemptsRequest extends FormRequest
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
        return [
            'add' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'add.required' => 'Neçə cəhd əlavə olunacağını yazın.',
            'add.integer' => 'Tam ədəd yazın.',
            'add.min' => 'Ən az 1 cəhd əlavə edin.',
            'add.max' => 'Bir dəfəyə ən çox 100 cəhd əlavə etmək olar.',
        ];
    }
}
