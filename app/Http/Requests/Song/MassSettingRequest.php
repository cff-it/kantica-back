<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\MassSettingDTO;
use App\Repositories\MassSettingRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Champs d'une messe chantée (KAN-99), à l'ajout (CreateMassSettingRequest) et à la modification
 * (UpdateMassSettingRequest) : `name` (100 caractères au plus, unique sans tenir compte de la casse ni des accents) et
 * `composer` (facultatif, 255 caractères au plus).
 */
abstract class MassSettingRequest extends FormRequest
{
    private const int NAME_MAX_LENGTH = 100;

    // Messe chantée à ne pas compter comme doublon : celle qu'on modifie, ou aucune à l'ajout
    abstract protected function massSettingIdToIgnore(): ?int;

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->uniqueNameRule(),],
            'composer' => ['nullable', 'string', 'max:255',],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'   => 'Le nom de la messe chantée est obligatoire.',
            'name.string'     => 'Le nom de la messe chantée doit être un texte.',
            'name.max'        => 'Le nom de la messe chantée ne peut pas dépasser :max caractères.',
            'composer.string' => 'Le compositeur doit être un texte.',
            'composer.max'    => 'Le compositeur ne peut pas dépasser :max caractères.',
        ];
    }

    public function toDTO(): MassSettingDTO
    {
        return new MassSettingDTO(
            id: $this->massSettingIdToIgnore(),
            name: $this->input('name'),
            composer: $this->input('composer'),
        );
    }

    // « messe de saint boniface » est refusé si « Messe de saint Boniface » existe : la règle `unique` serait sensible à la
    // casse sous PostgreSQL
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(MassSettingRepository::class)
                ->isNameTaken($value, $this->massSettingIdToIgnore())) {
                $fail('Cette messe chantée existe déjà.');
            }
        };
    }
}
