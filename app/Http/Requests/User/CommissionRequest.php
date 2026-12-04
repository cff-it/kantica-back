<?php

namespace App\Http\Requests\User;

use App\DTOs\User\CommissionDTO;
use App\Repositories\CommissionRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nom d'une commission (KAN-114), à l'ajout (CreateCommissionRequest) et au renommage (UpdateCommissionRequest) : `name`, 50
 * caractères au plus, unique sans tenir compte de la casse ni des accents (décision du cadrage : nom unique, sans responsable).
 */
abstract class CommissionRequest extends FormRequest
{
    private const int NAME_MAX_LENGTH = 50;

    // Commission à ne pas compter comme doublon : celle qu'on renomme, ou aucune à l'ajout
    abstract protected function commissionIdToIgnore(): ?int;

    // Les espaces autour du nom sont déjà retirés (middleware TrimStrings) : « Liturgie » et « Liturgie  » sont le même nom
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->uniqueNameRule(),],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de la commission est obligatoire.',
            'name.string'   => 'Le nom de la commission doit être un texte.',
            'name.max'      => 'Le nom de la commission ne peut pas dépasser :max caractères.',
        ];
    }

    public function toDTO(): CommissionDTO
    {
        return new CommissionDTO(
            id: $this->commissionIdToIgnore(),
            name: $this->validated('name'),
        );
    }

    // « liturgie » est refusé si « Liturgie » existe : la règle `unique` serait sensible à la casse sous PostgreSQL
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(CommissionRepository::class)
                ->isNameTaken($value, $this->commissionIdToIgnore())) {
                $fail('Cette commission existe déjà.');
            }
        };
    }
}
