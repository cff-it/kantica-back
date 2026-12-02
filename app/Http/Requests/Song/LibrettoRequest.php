<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\LibrettoDTO;
use App\Repositories\LibrettoRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Champs d'un livret (KAN-96), à l'ajout (CreateLibrettoRequest) et à la modification (UpdateLibrettoRequest) : `name`
 * (50 caractères au plus, unique sans tenir compte de la casse ni des accents) et `color` (« #rrggbb », la couleur de sa
 * couverture : une seule, décision du cadrage).
 */
abstract class LibrettoRequest extends FormRequest
{
    // Un nom de livret tient sur une ligne du répertoire (« Livret bleu · p. 41 »)
    private const int NAME_MAX_LENGTH = 50;

    // Livret à ne pas compter comme doublon : celui qu'on modifie, ou aucun à l'ajout
    abstract protected function librettoIdToIgnore(): ?int;

    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->uniqueNameRule(),],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/',],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'  => 'Le nom du livret est obligatoire.',
            'name.string'    => 'Le nom du livret doit être un texte.',
            'name.max'       => 'Le nom du livret ne peut pas dépasser :max caractères.',
            'color.required' => 'La couleur du livret est obligatoire.',
            'color.string'   => 'La couleur doit être au format #rrggbb.',
            'color.regex'    => 'La couleur doit être au format #rrggbb.',
        ];
    }

    public function toDTO(): LibrettoDTO
    {
        return new LibrettoDTO(
            id: $this->librettoIdToIgnore(),
            name: $this->input('name'),
            // Couleur rangée en minuscules : « #3A6FC9 » et « #3a6fc9 » sont la même couleur
            color: strtolower($this->input('color')),
        );
    }

    // « livret bleu » est refusé si « Livret bleu » existe : la règle `unique` serait sensible à la casse sous PostgreSQL
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(LibrettoRepository::class)
                ->isNameTaken($value, $this->librettoIdToIgnore())) {
                $fail('Ce livret existe déjà.');
            }
        };
    }
}
