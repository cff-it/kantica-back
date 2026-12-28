<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Http\UploadedFile;

// PDF d'un document importé : 10 Mo au plus, type reconnu sur le contenu (un texte renommé en `.pdf` est refusé)
trait ValidatesDocumentFile
{
    /**
     * @return list<string>
     */
    protected function fileRules(): array
    {
        return ['file', 'mimes:pdf', 'max:10240',];
    }

    /**
     * @return array<string, string>
     */
    protected function fileMessages(): array
    {
        return [
            'file.required' => 'Choisissez le PDF à importer.',
            'file.file'     => 'Le fichier n\'a pas pu être envoyé.',
            'file.uploaded' => 'Le fichier n\'a pas pu être envoyé : il dépasse peut-être 10 Mo.',
            'file.mimes'    => 'Le document doit être un PDF.',
            'file.max'      => 'Le PDF ne peut pas dépasser 10 Mo.',
        ];
    }

    // Nom du fichier choisi, nettoyé comme celui d'une partition (StoreSongScoreRequest::scoreName)
    protected function cleanFileName(UploadedFile $file): string
    {
        $name = (string) preg_replace(['/\s/u', '/[\p{Cc}\p{Cf}]/u', '/ {2,}/',], [' ', '', ' ',], $file->getClientOriginalName());
        $name = mb_substr(trim($name), 0, 255);

        return $name !== '' ? $name : 'document.pdf';
    }
}
