<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Statut du programme d'une messe (KAN-110), réponse de son changement. Depuis KAN-105, le lien du programme est l'adresse de
// la messe : `uuid` remplace le jeton du lien de partage
class MassStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'     => $this->id,
            'uuid'   => $this->uuid,
            'status' => $this->effectiveStatus()->value,
        ];
    }
}
