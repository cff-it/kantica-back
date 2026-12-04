<?php

namespace App\Http\Requests\Member;

use App\Repositories\VoiceRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nom d'un type de voix (KAN-116), à l'ajout (CreateVoiceTypeRequest) et au renommage (UpdateVoiceTypeRequest) : `name`, 50
 * caractères au plus, unique dans son pupitre sans tenir compte de la casse ni des accents (« Léger » existe dans le pupitre
 * Soprano comme dans le pupitre Ténor).
 */
abstract class VoiceTypeRequest extends FormRequest
{
    private const int NAME_MAX_LENGTH = 50;

    // Pupitre du type, null s'il n'est pas reconnu (son erreur est déjà donnée)
    abstract protected function voiceGroupId(): ?int;

    // Type à ne pas compter comme doublon : celui qu'on renomme, ou aucun à l'ajout
    abstract protected function typeIdToIgnore(): ?int;

    /**
     * @return array<string, mixed>
     */
    protected function nameRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, $this->uniqueNameRule(),],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function nameMessages(): array
    {
        return [
            'name.required' => 'Le nom du type de voix est obligatoire.',
            'name.string'   => 'Le nom du type de voix doit être un texte.',
            'name.max'      => 'Le nom du type de voix ne peut pas dépasser :max caractères.',
        ];
    }

    // Les espaces autour du nom sont déjà retirés (middleware TrimStrings). « leger » est refusé si « Léger » existe dans le
    // pupitre : la règle `unique` serait sensible à la casse et aux accents
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $groupId = $this->voiceGroupId();

            if (is_string($value) && $groupId !== null && $this->container->make(VoiceRepository::class)
                ->isTypeNameTaken($groupId, $value, $this->typeIdToIgnore())) {
                $fail('Ce type de voix existe déjà dans ce pupitre.');
            }
        };
    }
}
