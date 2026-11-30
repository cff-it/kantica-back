<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongThemeRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Champs d'un thème liturgique (KAN-23), à l'ajout (CreateLiturgicalThemeRequest) et à la modification
 * (UpdateLiturgicalThemeRequest) : `name` (50 caractères au plus, unique sans tenir compte de la casse) et `color`, couleur
 * libre au format « #rrggbb ».
 */
abstract class LiturgicalThemeRequest extends FormRequest
{
    // Un badge de thème tient sur une ligne
    private const int NAME_MAX_LENGTH = 50;

    // Thème à ne pas compter comme doublon : celui qu'on modifie, ou aucun à l'ajout
    abstract protected function themeIdToIgnore(): ?int;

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
            'name.required'  => 'Le nom du thème est obligatoire.',
            'name.max'       => 'Le nom du thème ne peut pas dépasser :max caractères.',
            'color.required' => 'La couleur du thème est obligatoire.',
            'color.regex'    => 'La couleur doit être au format #rrggbb.',
        ];
    }

    // Couleur rangée en minuscules : « #C9A227 » et « #c9a227 » sont la même couleur
    protected function color(): string
    {
        return strtolower($this->input('color'));
    }

    // « noël » est refusé si « Noël » existe : la règle `unique` serait sensible à la casse sous PostgreSQL
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(SongThemeRepository::class)->isNameTaken($value, $this->themeIdToIgnore())) {
                $fail('Ce thème existe déjà.');
            }
        };
    }
}
