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
        return $this->user()->can('manageScores', $songs->findById((int) $this->route('song')));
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

    // Nom affiché de la partition (liste, en-tête Content-Disposition) : le nom du fichier choisi par l'admin, sans
    // caractère de contrôle ni de mise en forme invisible (un U+202E inverserait l'affichage, « fdp.exe » se lisant
    // « exe.pdf »), espaces réduits, 255 caractères au plus ; « partition.pdf » s'il n'en reste rien (revue de la PR)
    public function scoreName(): string
    {
        $file = $this->uploadedScore();
        // Blancs (tabulation, retour à la ligne) en espaces, puis autres caractères de contrôle ou invisibles retirés, puis
        // espaces réduits ; un nom mal encodé (UTF-8 invalide) ne donne rien
        $name = (string) preg_replace(['/\s/u', '/[\p{Cc}\p{Cf}]/u', '/ {2,}/',], [' ', '', ' ',], $file->getClientOriginalName());
        $name = mb_substr(trim($name), 0, 255);

        return $name !== '' ? $name : 'partition.'.$file->extension();
    }
}
