<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Ancien lien de partage d'un programme (KAN-11) : l'UUID de la messe, pour aller à sa nouvelle adresse (KAN-105). Rien d'autre
class PublicMassLinkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['uuid' => $this->uuid,];
    }
}
