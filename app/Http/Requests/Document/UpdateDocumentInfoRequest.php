<?php

namespace App\Http\Requests\Document;

use App\DTOs\Document\DocumentInfoDTO;
use App\Http\Requests\Concerns\ValidatesDocumentInfo;
use Illuminate\Foundation\Http\FormRequest;

// Informations d'un document, complètes : un champ facultatif absent ou vide est effacé. `version` est celle que l'écran a lue
class UpdateDocumentInfoRequest extends FormRequest
{
    use ValidatesDocumentInfo;

    public function rules(): array
    {
        return [...$this->infoRules(), 'version' => ['required', 'integer', 'min:1',],];
    }

    public function messages(): array
    {
        return [...$this->infoMessages(), 'version.*' => 'La version du document est obligatoire.',];
    }

    public function toDTO(): DocumentInfoDTO
    {
        return $this->info();
    }
}
