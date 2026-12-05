<?php

namespace App\Http\Requests\Concerns;

/**
 * Place d'une diapositive ajoutée, déplacée ou remise de la corbeille (KAN-126) : `after`, l'UUID de la diapositive derrière
 * laquelle la poser, ou `null` pour la poser au début. La clé est obligatoire, même nulle : une requête qui l'oublie ne pose
 * pas la diapositive en tête par erreur. Que cette diapositive existe se vérifie messe verrouillée (MassSlideService::findAfter)
 */
trait ValidatesSlidePlace
{
    private function slidePlaceRules(): array
    {
        return [
            'after' => ['present', 'nullable', 'string', 'uuid',],
        ];
    }

    private function slidePlaceMessages(): array
    {
        return [
            'after.present' => 'La place de la diapositive est obligatoire.',
            'after.string'  => 'La place de la diapositive est invalide.',
            'after.uuid'    => 'La place de la diapositive est invalide.',
        ];
    }

    // UUID comparé en minuscules, comme celui de la route
    private function slidePlace(): ?string
    {
        $after = $this->input('after');

        return $after === null ? null : strtolower($after);
    }
}
