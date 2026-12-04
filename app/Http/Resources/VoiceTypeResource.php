<?php

namespace App\Http\Resources;

use App\Models\Voice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un type de voix (KAN-116) : son nom et le nombre de fiches qui le portent (fenêtre de suppression de l'écran « Types de
 * voix »). Son pupitre est celui de la liste qui le contient (VoiceGroupTypesResource).
 *
 * @property Voice $resource
 */
class VoiceTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->resource->id,
            'name'          => $this->resource->name,
            'members_count' => (int) $this->resource->profiles_count,
        ];
    }
}
