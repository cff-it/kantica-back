<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\SongCategoryDTO;
use App\Enums\SongCategoryFamily;
use App\Repositories\SongCategoryRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Champs d'une catégorie de chants (KAN-95), à l'ajout (CreateSongCategoryRequest) et à la modification
 * (UpdateSongCategoryRequest) : `name` (50 caractères au plus, unique dans sa famille sans tenir compte de la casse ni
 * des accents), `color` (« #rrggbb ») et `family` (`ordinary` ou `theme` : un temps liturgique ne se saisit pas). Changer
 * la famille reclasse la catégorie, avec ses chants.
 */
abstract class SongCategoryRequest extends FormRequest
{
    // Une pastille de catégorie tient sur une ligne
    private const int NAME_MAX_LENGTH = 50;

    // Catégorie à ne pas compter comme doublon : celle qu'on modifie, ou aucune à l'ajout
    abstract protected function categoryIdToIgnore(): ?int;

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->uniqueNameRule(),],
            'color'  => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/',],
            'family' => ['required', 'string', Rule::enum(SongCategoryFamily::class)->only(SongCategoryFamily::editable()),],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'   => 'Le nom de la catégorie est obligatoire.',
            'name.string'     => 'Le nom de la catégorie doit être un texte.',
            'name.max'        => 'Le nom de la catégorie ne peut pas dépasser :max caractères.',
            'color.required'  => 'La couleur de la catégorie est obligatoire.',
            'color.string'    => 'La couleur doit être au format #rrggbb.',
            'color.regex'     => 'La couleur doit être au format #rrggbb.',
            'family.required' => 'La famille de la catégorie est obligatoire.',
            'family.string'   => 'La famille doit être l\'ordinaire de la liturgie ou un thème.',
            'family.enum'     => 'La famille doit être l\'ordinaire de la liturgie ou un thème.',
        ];
    }

    public function toDTO(): SongCategoryDTO
    {
        return new SongCategoryDTO(
            id: $this->categoryIdToIgnore(),
            name: $this->input('name'),
            // Couleur rangée en minuscules : « #C9A227 » et « #c9a227 » sont la même couleur
            color: strtolower($this->input('color')),
            family: SongCategoryFamily::from($this->input('family')),
        );
    }

    // « noël » est refusé si « Noël » existe dans la même famille : la règle `unique` serait sensible à la casse sous
    // PostgreSQL. Le même nom reste permis dans une autre famille
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $family = SongCategoryFamily::tryFrom((string) $this->input('family'));

            if (is_string($value) && $family !== null && $this->container->make(SongCategoryRepository::class)
                ->isNameTaken($value, $family, $this->categoryIdToIgnore())) {
                $fail('Cette catégorie existe déjà dans cette famille.');
            }
        };
    }
}
