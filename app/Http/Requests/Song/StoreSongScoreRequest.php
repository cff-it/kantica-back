<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

// Dépôt d'une partition (KAN-100, admin) : un fichier PDF, JPEG ou PNG de 10 Mo au plus (décision du cadrage). `mimes`
// reconnaît le type sur le contenu du fichier, pas sur son nom : un texte renommé en `.pdf` est refusé
class StoreSongScoreRequest extends FormRequest
{
    private const int MAX_KILOBYTES = 10240;

    // Le chant est lu ici (404 s'il n'existe pas) ; le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(SongRepository $songs): bool
    {
        return $this->user()->can('update', $songs->findById((int) $this->route('song')));
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KILOBYTES,],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choisissez le fichier de la partition.',
            'file.file'     => 'Le fichier n\'a pas pu être envoyé.',
            'file.uploaded' => 'Le fichier n\'a pas pu être envoyé : il dépasse peut-être 10 Mo.',
            'file.mimes'    => 'La partition doit être un PDF, un JPEG ou un PNG.',
            'file.max'      => 'La partition ne peut pas dépasser 10 Mo.',
        ];
    }

    public function uploadedScore(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }
}
