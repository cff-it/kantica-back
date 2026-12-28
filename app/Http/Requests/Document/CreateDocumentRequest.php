<?php

namespace App\Http\Requests\Document;

use App\DTOs\Document\CreateDocumentDTO;
use App\Http\Requests\Concerns\ValidatesDocumentContent;
use App\Http\Requests\Concerns\ValidatesDocumentFile;
use App\Http\Requests\Concerns\ValidatesDocumentInfo;
use Illuminate\Foundation\Http\FormRequest;

// Nouveau document : avec `file` (multipart), un PDF importé ; sinon un document rédigé, avec ou sans `content` de départ. Le
// droit est contrôlé par la route
class CreateDocumentRequest extends FormRequest
{
    use ValidatesDocumentContent;
    use ValidatesDocumentFile;
    use ValidatesDocumentInfo;

    public function rules(): array
    {
        return [
            ...$this->infoRules(),
            'file'    => ['sometimes', ...$this->fileRules(),],
            'content' => ['nullable', 'prohibits:file', 'array', $this->contentRule(),],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->infoMessages(),
            ...$this->fileMessages(),
            'content.array'     => 'Le contenu du document est illisible.',
            'content.prohibits' => 'Un document est soit importé, soit rédigé.',
        ];
    }

    public function toDTO(): CreateDocumentDTO
    {
        $file = $this->file('file');

        return new CreateDocumentDTO(
            info: $this->info(),
            content: $this->cleanContent(),
            file: $file,
            fileName: $file === null ? null : $this->cleanFileName($file),
            userId: (int) $this->user()->id,
        );
    }
}
