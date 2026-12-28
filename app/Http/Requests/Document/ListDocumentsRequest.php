<?php

namespace App\Http\Requests\Document;

use Illuminate\Foundation\Http\FormRequest;

// Tous les documents, ou ceux d'un événement (`?event=`, son UUID ; un UUID inconnu donne une liste vide)
class ListDocumentsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['event' => ['nullable', 'string', 'uuid',],];
    }

    public function messages(): array
    {
        return ['event.*' => 'Cet événement n\'existe pas.',];
    }
}
