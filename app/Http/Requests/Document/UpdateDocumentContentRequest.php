<?php

namespace App\Http\Requests\Document;

use App\Http\Requests\Concerns\ValidatesDocumentContent;
use Illuminate\Foundation\Http\FormRequest;

// « Enregistrer » de l'éditeur : le contenu complet et la version que l'écran a lue
class UpdateDocumentContentRequest extends FormRequest
{
    use ValidatesDocumentContent;

    public function rules(): array
    {
        return [
            'content' => ['required', 'array', $this->contentRule(),],
            'version' => ['required', 'integer', 'min:1',],
        ];
    }

    public function messages(): array
    {
        return [
            'content.*' => 'Le contenu du document est illisible.',
            'version.*' => 'La version du document est obligatoire.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function documentContent(): array
    {
        return $this->cleanContent() ?? [];
    }
}
