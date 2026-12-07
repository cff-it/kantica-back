<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\StoreMassSlideImageDTO;
use App\Repositories\MassRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

// Image envoyée pour les diapositives d'une messe (KAN-127) : un PNG ou un JPEG de 10 Mo au plus (décision du cadrage), de
// 8000 pixels de côté au plus (une image plus grande pèserait trop une fois décodée, à l'écran comme dans PowerPoint). `mimes`
// reconnaît le type sur le contenu du fichier, pas sur son nom. La taille est lue une seule fois, par la dernière règle, puis
// passée à l'action (StoreMassSlideImageDTO)
class StoreMassSlideImageRequest extends FormRequest
{
    private const int MAX_KILOBYTES = 10240;

    private const int MAX_SIDE = 8000;

    // Largeur et hauteur du fichier, lues par imageSizeRule
    private ?int $width = null;

    private ?int $height = null;

    // La messe est lue ici (404 si elle n'existe pas, avant la validation) ; le droit est déjà contrôlé par la route
    public function authorize(MassRepository $masses): bool
    {
        $masses->findById((int) $this->route('mass'));

        return true;
    }

    public function rules(): array
    {
        return [
            // Un seul message, celui du premier refus : un texte renommé en « .png » n'a pas non plus de taille
            'file' => [
                'bail',
                'required',
                'file',
                'mimes:png,jpg,jpeg',
                'max:'.self::MAX_KILOBYTES,
                $this->imageSizeRule(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choisissez une image.',
            'file.file'     => 'L\'image n\'a pas pu être envoyée.',
            'file.uploaded' => 'L\'image n\'a pas pu être envoyée : elle dépasse peut-être 10 Mo.',
            'file.mimes'    => 'L\'image doit être un PNG ou un JPEG.',
            'file.max'      => 'L\'image ne peut pas dépasser 10 Mo.',
        ];
    }

    public function toDTO(): StoreMassSlideImageDTO
    {
        if ($this->width === null || $this->height === null) {
            throw new LogicException('Image envoyée lue avant sa validation.');
        }

        /** @var UploadedFile $file */
        $file = $this->file('file');

        return new StoreMassSlideImageDTO(
            massId: (int) $this->route('mass'),
            file: $file,
            width: $this->width,
            height: $this->height,
        );
    }

    // Taille illisible ou nulle malgré un début de PNG ou de JPEG (fichier coupé ou abîmé) : refusée avec son propre message
    // (revue de la PR : la règle `dimensions` donnait celui des 8000 pixels). Sinon chaque côté est borné, et la taille gardée
    // pour l'action
    private function imageSizeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $size = $value instanceof UploadedFile ? @getimagesize($value->getRealPath()) : false;

            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                $fail('Cette image est illisible : le fichier est peut-être abîmé. Choisissez-en un autre.');

                return;
            }

            if ($size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE) {
                $fail('L\'image ne peut pas dépasser '.self::MAX_SIDE.' pixels de côté.');

                return;
            }

            [$this->width, $this->height] = [$size[0], $size[1],];
        };
    }
}
