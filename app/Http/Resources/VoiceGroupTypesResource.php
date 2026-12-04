<?php

namespace App\Http\Resources;

use App\Models\VoiceGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un pupitre et ses types de voix (KAN-116), dans l'ordre de la liste. Le pupitre est désigné par son abréviation (S, A, T, B),
 * comme `voice_group` de la fiche ; l'écran lui donne son nom.
 *
 * @property VoiceGroup $resource
 */
class VoiceGroupTypesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'voice_group' => $this->resource->abbreviation,
            'types'       => VoiceTypeResource::collection($this->resource->voices)->resolve($request),
        ];
    }
}
