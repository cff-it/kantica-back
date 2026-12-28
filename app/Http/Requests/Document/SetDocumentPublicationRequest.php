<?php

namespace App\Http\Requests\Document;

use Illuminate\Foundation\Http\FormRequest;

class SetDocumentPublicationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['published' => ['required', 'boolean',],];
    }

    public function messages(): array
    {
        return ['published.*' => 'Précisez si le document est publié.',];
    }
}
