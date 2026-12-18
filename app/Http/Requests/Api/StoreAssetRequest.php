<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreAssetRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file', 'max:10240',
                'mimes:png,jpg,jpeg,webp',
                'mimetypes:image/png,image/jpeg,image/webp',
                'dimensions:min_width=16,min_height=16,max_width=6000,max_height=6000',
            ],
        ];
    }

    /**
     * Shown as-is in the editor, so in Azerbaijani and with the limits spelled out.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Şəkil faylı seçin.',
            'file.uploaded' => 'Fayl yüklənmədi: ən çox 10 MB ola bilər.',
            'file.max' => 'Şəkil ən çox 10 MB ola bilər.',
            'file.mimes' => 'Yalnız PNG, JPG və ya WEBP şəkil yükləyin.',
            'file.mimetypes' => 'Yalnız PNG, JPG və ya WEBP şəkil yükləyin.',
            'file.dimensions' => 'Şəkil ən az 16×16, ən çox 6000×6000 piksel ola bilər.',
        ];
    }
}
