<?php

namespace App\Http\Requests\Document;

use Illuminate\Foundation\Http\FormRequest;

class SetDocumentPublicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'published' => ['required', 'boolean',],
            'version'   => ['required', 'integer', 'min:1',],
        ];
    }

    public function messages(): array
    {
        return [
            'published.*' => 'Précisez si le document est publié.',
            'version.*'   => 'La version du document est obligatoire.',
        ];
    }
}
