<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\UpdateMassSlideDTO;
use App\Models\Mass;
use App\Support\SlideTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125) : la liste complète de ses objets, des zones de texte au
 * format de SlideTemplate, toutes leurs clés obligatoires (une autre clé est ignorée). Nombres et booléens en vrais types
 * JSON (`numeric:strict`, `boolean:strict`) : « 20 » ou « true » sont refusés. Chaque zone doit tenir dans la diapositive.
 * Le texte d'une zone n'est pas nettoyé de ses espaces : `objects.*.text` est exclu de TrimStrings (`bootstrap/app.php`), une
 * ligne vide en tête ou un retrait se gardent ; « » arrive à `null` (ConvertEmptyStringsToNull) et s'enregistre « »
 */
class UpdateMassSlideRequest extends FormRequest
{
    private const int MAX_OBJECTS = 50;

    // Comme le texte d'un élément d'une messe (UpdateMassPartRequest), qui peut être projeté
    private const int TEXT_MAX_LENGTH = 20000;

    // Taille du texte, en points (barre d'outils de l'éditeur, décision du cadrage)
    private const int MIN_SIZE = 8;

    private const int MAX_SIZE = 120;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return [
            'objects'                  => ['present', 'array', 'list', 'max:'.self::MAX_OBJECTS,],
            'objects.*'                => ['required', 'array',],
            'objects.*.id'             => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'distinct',],
            'objects.*.type'           => ['required', 'string', 'in:text',],
            'objects.*.x'              => ['required', 'numeric:strict', 'min:0',],
            'objects.*.y'              => ['required', 'numeric:strict', 'min:0',],
            'objects.*.width'          => ['required', 'numeric:strict', 'min:1',],
            'objects.*.height'         => ['required', 'numeric:strict', 'min:1',],
            'objects.*.text'           => ['present', 'nullable', 'string', 'max:'.self::TEXT_MAX_LENGTH,],
            'objects.*.font'           => ['required', 'string', Rule::in(SlideTemplate::FONTS),],
            'objects.*.size'           => ['required', 'integer:strict', 'between:'.self::MIN_SIZE.','.self::MAX_SIZE,],
            'objects.*.bold'           => ['required', 'boolean:strict',],
            'objects.*.italic'         => ['required', 'boolean:strict',],
            'objects.*.color'          => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/',],
            'objects.*.align'          => ['required', 'string', 'in:left,center,right',],
            'objects.*.uppercase'      => ['required', 'boolean:strict',],
            'objects.*.letter_spacing' => ['required', 'numeric:strict', 'between:0,20',],
            'objects.*.line_height'    => ['required', 'numeric:strict', 'between:0.8,3',],
        ];
    }

    public function messages(): array
    {
        return [
            'objects.present'          => 'Les objets de la diapositive sont obligatoires.',
            'objects.array'            => 'Les objets de la diapositive sont invalides.',
            'objects.list'             => 'Les objets de la diapositive sont invalides.',
            'objects.max'              => 'Une diapositive ne peut pas avoir plus de '.self::MAX_OBJECTS.' objets.',
            'objects.*'                => 'Cet objet est invalide.',
            'objects.*.id.distinct'    => 'Deux objets de la diapositive ont le même identifiant.',
            'objects.*.id'             => 'L\'identifiant de cet objet est invalide.',
            'objects.*.type'           => 'Une diapositive ne contient que des zones de texte.',
            'objects.*.x'              => 'La position de cette zone de texte est invalide.',
            'objects.*.y'              => 'La position de cette zone de texte est invalide.',
            'objects.*.width'          => 'La largeur de cette zone de texte est invalide.',
            'objects.*.height'         => 'La hauteur de cette zone de texte est invalide.',
            'objects.*.text.max'       => 'Le texte d\'une zone ne peut pas dépasser '.self::TEXT_MAX_LENGTH.' caractères.',
            'objects.*.text'           => 'Le texte de cette zone est invalide.',
            'objects.*.font'           => 'La police doit être Cormorant Garamond ou Source Sans 3.',
            'objects.*.size'           => 'La taille du texte doit être un nombre entier de '.self::MIN_SIZE.' à '.self::MAX_SIZE
                .' points.',
            'objects.*.bold'           => 'Le gras doit être activé ou non.',
            'objects.*.italic'         => 'L\'italique doit être activé ou non.',
            'objects.*.color'          => 'La couleur doit être au format #rrggbb.',
            'objects.*.align'          => 'L\'alignement doit être à gauche, centré ou à droite.',
            'objects.*.uppercase'      => 'Les capitales doivent être activées ou non.',
            'objects.*.letter_spacing' => 'L\'espacement des lettres doit être compris entre 0 et 20 points.',
            'objects.*.line_height'    => 'L\'interligne doit être compris entre 0,8 et 3.',
        ];
    }

    // Chaque zone de texte tient dans la diapositive (1280 × 720), une fois tout le reste valide
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (array_values($this->input('objects')) as $index => $object) {
                    if (!SlideTemplate::fits($object)) {
                        $validator->errors()->add("objects.{$index}", 'Cette zone de texte dépasse de la diapositive.');
                    }
                }
            },
        ];
    }

    public function toDTO(): UpdateMassSlideDTO
    {
        return new UpdateMassSlideDTO(
            massId: (int) $this->route('mass'),
            slideUuid: (string) $this->route('slide'),
            // L'ordre envoyé est l'ordre d'empilement (les données validées sont reconstruites règle par règle)
            objects: array_values($this->input('objects')),
        );
    }
}
