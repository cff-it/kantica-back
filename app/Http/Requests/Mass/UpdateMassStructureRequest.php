<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\MassStructureElementDTO;
use App\Enums\MassElementKind;
use App\Enums\MassReading;
use App\Models\MassPartType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Structure des messes (KAN-107) : la liste complète, dans l'ordre ; un élément sans `id` est créé, un élément absent est
// retiré de la structure (les messes gardent leur copie)
class UpdateMassStructureRequest extends FormRequest
{
    private const int ELEMENTS_MAX_COUNT = 50;

    private const int LABEL_MAX_LENGTH = 100;

    // Comme les identifiants des routes (18 chiffres) : au-delà, `exists` finirait en erreur 500 sous PostgreSQL
    private const int MAX_ID = 999_999_999_999_999_999;

    // Contrôlée par la route, puis ici, avec la classe : admin et secrétaire
    public function authorize(): bool
    {
        return $this->user()->can('update', MassPartType::class);
    }

    protected function prepareForValidation(): void
    {
        $elements = $this->input('elements');

        if (!is_array($elements)) {
            return;
        }

        // Espaces autour du libellé retirés ; une chaîne vide devient absente (refusée)
        $this->merge(['elements' => array_map(fn (mixed $element) => is_array($element) && is_string($element['label'] ?? null)
            ? [...$element, 'label' => trim($element['label']) === '' ? null : trim($element['label'])]
            : $element, $elements),]);
    }

    public function rules(): array
    {
        return [
            'elements'               => ['required', 'array', 'list', 'min:1', 'max:'.self::ELEMENTS_MAX_COUNT,],
            'elements.*'             => ['array',],
            'elements.*.id'          => [
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_ID, 'distinct', Rule::exists('mass_part_types', 'id'),
            ],
            'elements.*.label'       => ['required', 'string', 'max:'.self::LABEL_MAX_LENGTH, $this->distinctLabelRule(),],
            'elements.*.kind'        => ['required', Rule::enum(MassElementKind::class),],
            // Catégorie de l'ordinaire de la liturgie (KAN-95) : guide les suggestions de chants (KAN-108)
            'elements.*.category_id' => [
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_ID,
                Rule::exists('song_categories', 'id')->where('family', 'ordinary'),
            ],
            'elements.*.sunday_only' => ['required', 'boolean',],
            'elements.*.allows_song' => ['required', 'boolean',],
            'elements.*.allows_text' => ['required', 'boolean',],
            // Lecture du jour reçue de l'AELF (KAN-109) : une seule fois dans la structure. Absente : aucune
            'elements.*.reading'     => ['nullable', Rule::enum(MassReading::class), 'distinct',],
        ];
    }

    public function messages(): array
    {
        return [
            'elements.required'             => 'La structure doit avoir au moins un élément.',
            'elements.array'                => 'La structure est invalide.',
            'elements.list'                 => 'La structure est invalide.',
            'elements.min'                  => 'La structure doit avoir au moins un élément.',
            'elements.max'                  => 'La structure ne peut pas dépasser '.self::ELEMENTS_MAX_COUNT.' éléments.',
            'elements.*.array'              => 'Cet élément est invalide.',
            'elements.*.id.integer'         => 'Cet élément est invalide.',
            'elements.*.id.min'             => 'Cet élément est invalide.',
            'elements.*.id.max'             => 'Cet élément est invalide.',
            'elements.*.id.distinct'        => 'Cet élément est en double.',
            'elements.*.id.exists'          => 'Cet élément vient d\'être retiré de la structure : rechargez la page.',
            'elements.*.label.required'     => 'Le libellé est obligatoire.',
            'elements.*.label.string'       => 'Le libellé est invalide.',
            'elements.*.label.max'          => 'Le libellé ne peut pas dépasser '.self::LABEL_MAX_LENGTH.' caractères.',
            'elements.*.kind.required'      => 'Le type est obligatoire.',
            'elements.*.kind.enum'          => 'Le type doit être chant, lecture, prière, annonce, antienne ou autre.',
            'elements.*.category_id.*'      => 'Cette catégorie n\'existe pas dans l\'ordinaire de la liturgie.',
            'elements.*.sunday_only.*'      => '« Dimanche seulement » est invalide.',
            'elements.*.allows_song.*'      => '« Avec un chant » est invalide.',
            'elements.*.allows_text.*'      => '« Avec un texte » est invalide.',
            'elements.*.reading.enum'       => 'La lecture doit être la 1re lecture, le psaume, la 2e lecture, l\'acclamation ou l\'Évangile.',
            'elements.*.reading.distinct'   => 'Cette lecture est déjà reçue par un autre élément.',
        ];
    }

    /**
     * Les éléments, dans l'ordre envoyé. Ce qu'un élément accepte est ramené à son type : un chant accepte toujours un chant,
     * un autre élément toujours un texte ; la catégorie de l'ordinaire n'a de sens que pour un élément qui accepte un chant.
     *
     * @return list<MassStructureElementDTO>
     */
    public function toDTOs(): array
    {
        // Les données validées gardent les rangs envoyés, mais pas leur ordre : Laravel les reconstruit règle par règle, et
        // un élément sans `id` arrive après les autres. Le rang fait l'ordre de la structure
        $elements = $this->validated('elements');
        ksort($elements);

        return array_map(function (array $element) {
            $kind = MassElementKind::from($element['kind']);
            $allowsSong = $kind->alwaysAcceptsSong() || (bool) $element['allows_song'];
            $reading = isset($element['reading']) ? MassReading::from($element['reading']) : null;

            return new MassStructureElementDTO(
                id: isset($element['id']) ? (int) $element['id'] : null,
                label: $element['label'],
                kind: $kind,
                categoryId: $allowsSong && isset($element['category_id']) ? (int) $element['category_id'] : null,
                sundayOnly: (bool) $element['sunday_only'],
                allowsSong: $allowsSong,
                // Un élément qui reçoit une lecture porte son texte
                allowsText: $kind->alwaysAcceptsText() || (bool) $element['allows_text'] || $reading !== null,
                reading: $reading,
                setsReading: array_key_exists('reading', $element),
            );
        }, array_values($elements));
    }

    // Deux éléments ne portent pas le même libellé, sans tenir compte de la casse ni des accents (« Kyrie » et « kyrie »)
    private function distinctLabelRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $index = (int) Str::between($attribute, 'elements.', '.label');
            $earlier = array_column(array_slice(array_values($this->input('elements') ?? []), 0, $index), 'label');
            $key = fn (mixed $label) => is_string($label) ? Str::ascii(Str::lower(trim($label))) : null;

            if (is_string($value) && in_array($key($value), array_map($key, $earlier), true)) {
                $fail('Ce libellé est déjà dans la structure.');
            }
        };
    }
}
