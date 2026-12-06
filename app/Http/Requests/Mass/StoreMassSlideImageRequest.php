<?php

namespace App\Http\Requests\Mass;

use App\Repositories\MassRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

// Image envoyée pour les diapositives d'une messe (KAN-127) : un PNG ou un JPEG de 10 Mo au plus (décision du cadrage), de
// 8000 pixels de côté au plus (une image plus grande pèserait trop une fois décodée, à l'écran comme dans PowerPoint). `mimes`
// reconnaît le type sur le contenu du fichier, pas sur son nom
class StoreMassSlideImageRequest extends FormRequest
{
    private const int MAX_KILOBYTES = 10240;

    private const int MAX_SIDE = 8000;

    // La messe est lue ici (404 si elle n'existe pas, avant la validation) ; le droit est déjà contrôlé par la route
    public function authorize(MassRepository $masses): bool
    {
        $masses->findById((int) $this->route('mass'));

        return true;
    }

    public function rules(): array
    {
        return [
            // Un seul message, celui du premier refus : un texte renommé en « .png » n'a pas non plus de dimensions
            'file' => [
                'bail',
                'required',
                'file',
                'mimes:png,jpg,jpeg',
                'max:'.self::MAX_KILOBYTES,
                'dimensions:max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required'   => 'Choisissez une image.',
            'file.file'       => 'L\'image n\'a pas pu être envoyée.',
            'file.uploaded'   => 'L\'image n\'a pas pu être envoyée : elle dépasse peut-être 10 Mo.',
            'file.mimes'      => 'L\'image doit être un PNG ou un JPEG.',
            'file.max'        => 'L\'image ne peut pas dépasser 10 Mo.',
            'file.dimensions' => 'L\'image ne peut pas dépasser '.self::MAX_SIDE.' pixels de côté.',
        ];
    }

    public function uploadedImage(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }
}
