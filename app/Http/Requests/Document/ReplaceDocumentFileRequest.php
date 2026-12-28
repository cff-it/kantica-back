<?php

namespace App\Http\Requests\Document;

use App\Http\Requests\Concerns\ValidatesDocumentFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ReplaceDocumentFileRequest extends FormRequest
{
    use ValidatesDocumentFile;

    public function rules(): array
    {
        return [
            'file'    => ['required', ...$this->fileRules(),],
            'version' => ['required', 'integer', 'min:1',],
        ];
    }

    public function messages(): array
    {
        return [...$this->fileMessages(), 'version.*' => 'La version du document est obligatoire.',];
    }

    public function document(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }

    public function documentName(): string
    {
        return $this->cleanFileName($this->document());
    }
}
