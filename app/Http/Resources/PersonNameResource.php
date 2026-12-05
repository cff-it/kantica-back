<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

// Ressources qui nomment un compte (KAN-120 : qui a saisi ou annulé un paiement) : identifiant, UUID, prénoms et nom, comme
// le responsable de la fiche d'un événement
abstract class PersonNameResource extends JsonResource
{
    /**
     * @return array{id: int, uuid: string, first_name: string|null, last_name: string|null}|null
     */
    protected function person(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id'         => $user->id,
            'uuid'       => $user->uuid,
            'first_name' => $user->firstnames->isEmpty() ? null : $user->firstnames->pluck('first_name')->implode(' '),
            'last_name'  => $user->last_name,
        ];
    }
}
