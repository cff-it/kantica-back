<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\EventTypeDTO;
use App\Models\Event;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Types d'événements (KAN-117, « Réglages des événements ») : la liste complète, dans l'ordre, chacun avec son nom (unique
 * sans casse ni accents, 50 caractères au plus), sa couleur (« #rrggbb ») et `hidden`. Un type sans `id` est ajouté ; un
 * type absent est refusé par l'Action (un type ne se supprime pas, il se masque).
 */
class SaveEventTypesRequest extends FormRequest
{
    private const int TYPES_MAX_COUNT = 50;

    private const int NAME_MAX_LENGTH = 50;

    private const int MAX_ID = 999_999_999_999_999_999;

    // Défense en profondeur : la route contrôle déjà le droit « gérer les événements » avec la Policy
    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings', Event::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'types'          => ['required', 'array', 'list', 'min:1', 'max:'.self::TYPES_MAX_COUNT,],
            'types.*'        => ['array',],
            'types.*.id'     => [
                'nullable', 'bail', 'integer', 'min:1', 'max:'.self::MAX_ID, 'distinct', Rule::exists('event_types', 'id'),
            ],
            'types.*.name'   => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->distinctNameRule(),],
            'types.*.color'  => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/',],
            'types.*.hidden' => ['required', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'types.required'        => 'La liste des types d\'événements ne peut pas être vide.',
            'types.array'           => 'La liste des types d\'événements est invalide.',
            'types.list'            => 'La liste des types d\'événements est invalide.',
            'types.min'             => 'La liste des types d\'événements ne peut pas être vide.',
            'types.max'             => 'La liste ne peut pas dépasser '.self::TYPES_MAX_COUNT.' types d\'événements.',
            'types.*.array'         => 'Ce type d\'événement est invalide.',
            'types.*.id.integer'    => 'Ce type d\'événement est invalide.',
            'types.*.id.min'        => 'Ce type d\'événement est invalide.',
            'types.*.id.max'        => 'Ce type d\'événement est invalide.',
            'types.*.id.distinct'   => 'Ce type d\'événement est en double.',
            'types.*.id.exists'     => 'Ce type d\'événement n\'existe pas : rechargez la page.',
            'types.*.name.required' => 'Le nom du type est obligatoire.',
            'types.*.name.string'   => 'Le nom du type doit être un texte.',
            'types.*.name.max'      => 'Le nom du type ne peut pas dépasser '.self::NAME_MAX_LENGTH.' caractères.',
            'types.*.color.*'       => 'La couleur doit être au format #rrggbb.',
            'types.*.hidden.*'      => '« Masqué » doit valoir vrai ou faux.',
        ];
    }

    /**
     * Les types, dans l'ordre envoyé.
     *
     * @return list<EventTypeDTO>
     */
    public function toDTOs(): array
    {
        // Les données validées gardent les rangs envoyés, mais pas leur ordre : Laravel les reconstruit règle par règle, et
        // un type sans `id` arrive après les autres. Le rang fait l'ordre de la liste
        $types = $this->validated('types');
        ksort($types);

        return array_map(fn (array $type) => new EventTypeDTO(
            id: isset($type['id']) ? (int) $type['id'] : null,
            name: $type['name'],
            color: $type['color'],
            hidden: (bool) $type['hidden'],
        ), array_values($types));
    }

    // Deux types ne portent pas le même nom, sans tenir compte de la casse ni des accents (« Messe » et « messe »)
    private function distinctNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $index = (int) Str::between($attribute, 'types.', '.name');
            $earlier = array_column(array_slice(array_values($this->input('types') ?? []), 0, $index), 'name');
            $key = fn (mixed $name) => is_string($name) ? Str::ascii(Str::lower(trim($name))) : null;

            if (is_string($value) && in_array($key($value), array_map($key, $earlier), true)) {
                $fail('Ce nom est déjà dans la liste.');
            }
        };
    }
}
