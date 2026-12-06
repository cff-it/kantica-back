<?php

namespace App\Http\Requests\Concerns;

use App\Support\SlideTemplate;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Objets d'une diapositive : la liste complète, enregistrée depuis l'éditeur (KAN-125, UpdateMassSlideRequest) ou donnée à une
 * diapositive ajoutée (KAN-126, CreateMassSlideRequest). Des objets au format de SlideTemplate : zones de texte, images et
 * formes (KAN-127), toutes les clés de leur type obligatoires (une autre clé est ignorée). Nombres et booléens en vrais types
 * JSON (`numeric:strict`, `boolean:strict`) : « 20 » ou « true » sont refusés. Chaque objet doit tenir dans la diapositive.
 * Le texte d'une zone n'est pas nettoyé de ses espaces : `objects.*.text` est exclu de TrimStrings (`bootstrap/app.php`), une
 * ligne vide en tête ou un retrait se gardent ; « » arrive à `null` (ConvertEmptyStringsToNull) et s'enregistre « ».
 *
 * Les règles propres à un type ne valent que pour lui (`exclude_unless`, dont l'astérisque désigne l'objet en cours) : les clés
 * d'une zone de texte envoyées avec une image sont ignorées. L'image d'un objet image est l'UUID d'une image de la messe,
 * vérifiée par l'action, messe verrouillée (MassSlideImageService::ensureAvailable)
 */
trait ValidatesSlideObjects
{
    private const int MAX_OBJECTS = 50;

    // Comme le texte d'un élément d'une messe (UpdateMassPartRequest), qui peut être projeté
    private const int TEXT_MAX_LENGTH = 20000;

    // Taille du texte, en points (barre d'outils de l'éditeur, décision du cadrage)
    private const int MIN_SIZE = 8;

    private const int MAX_SIZE = 120;

    // Types d'objets (KAN-127 : images et formes)
    private const array TYPES = ['text', 'image', 'shape',];

    private function slideObjectsRules(): array
    {
        $text = 'exclude_unless:objects.*.type,text';

        return [
            'objects'                  => ['present', 'array', 'list', 'max:'.self::MAX_OBJECTS,],
            'objects.*'                => ['required', 'array',],
            'objects.*.id'             => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'distinct',],
            'objects.*.type'           => ['required', 'string', 'in:'.implode(',', self::TYPES),],
            'objects.*.x'              => ['required', 'numeric:strict', 'min:0',],
            'objects.*.y'              => ['required', 'numeric:strict', 'min:0',],
            'objects.*.width'          => ['required', 'numeric:strict', 'min:1',],
            'objects.*.height'         => ['required', 'numeric:strict', 'min:1',],
            // Zone de texte
            'objects.*.text'           => [$text, 'present', 'nullable', 'string', 'max:'.self::TEXT_MAX_LENGTH,],
            'objects.*.font'           => [$text, 'required', 'string', Rule::in(SlideTemplate::FONTS),],
            'objects.*.size'           => [$text, 'required', 'integer:strict', 'between:'.self::MIN_SIZE.','.self::MAX_SIZE,],
            'objects.*.bold'           => [$text, 'required', 'boolean:strict',],
            'objects.*.italic'         => [$text, 'required', 'boolean:strict',],
            'objects.*.align'          => [$text, 'required', 'string', 'in:left,center,right',],
            'objects.*.uppercase'      => [$text, 'required', 'boolean:strict',],
            'objects.*.letter_spacing' => [$text, 'required', 'numeric:strict', 'between:0,20',],
            'objects.*.line_height'    => [$text, 'required', 'numeric:strict', 'between:0.8,3',],
            // Zone de texte et forme
            'objects.*.color'          => ['exclude_if:objects.*.type,image', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/',],
            // Image
            'objects.*.image'          => ['exclude_unless:objects.*.type,image', 'required', 'string', 'uuid',],
            // Forme
            'objects.*.shape'          => ['exclude_unless:objects.*.type,shape', 'required', 'string', 'in:'.implode(',', SlideTemplate::SHAPES),],
        ];
    }

    private function slideObjectsMessages(): array
    {
        return [
            'objects.present'          => 'Les objets de la diapositive sont obligatoires.',
            'objects.array'            => 'Les objets de la diapositive sont invalides.',
            'objects.list'             => 'Les objets de la diapositive sont invalides.',
            'objects.max'              => 'Une diapositive ne peut pas avoir plus de '.self::MAX_OBJECTS.' objets.',
            'objects.*'                => 'Cet objet est invalide.',
            'objects.*.id.distinct'    => 'Deux objets de la diapositive ont le même identifiant.',
            'objects.*.id'             => 'L\'identifiant de cet objet est invalide.',
            'objects.*.type'           => 'Un objet est une zone de texte, une image ou une forme.',
            'objects.*.x'              => 'La position de cet objet est invalide.',
            'objects.*.y'              => 'La position de cet objet est invalide.',
            'objects.*.width'          => 'La largeur de cet objet est invalide.',
            'objects.*.height'         => 'La hauteur de cet objet est invalide.',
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
            'objects.*.image'          => 'L\'image de cet objet est invalide.',
            'objects.*.shape'          => 'La forme doit être un rectangle ou une ellipse.',
        ];
    }

    // Chaque objet tient dans la diapositive (1280 × 720), une fois tout le reste valide : à rendre par `after()`
    private function slideObjectsFit(): Closure
    {
        return function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (array_values($this->input('objects')) as $index => $object) {
                if (!SlideTemplate::fits($object)) {
                    $validator->errors()->add("objects.{$index}", 'Cet objet dépasse de la diapositive.');
                }
            }
        };
    }

    /**
     * Les objets dans l'ordre envoyé, qui est l'ordre d'empilement (les données validées sont reconstruites règle par règle)
     *
     * @return list<array<string, mixed>>
     */
    private function slideObjects(): array
    {
        return array_values($this->input('objects'));
    }
}
