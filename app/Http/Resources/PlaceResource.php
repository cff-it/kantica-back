<?php

namespace App\Http\Resources;

use App\Models\Place;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lieu d'un événement (KAN-117) : nom, adresse et coordonnées GPS (degrés décimaux, null sans coordonnées) ;
 * `events_count` dans la liste des lieux (un lieu qui sert ne se supprime pas).
 *
 * @mixin Place
 */
class PlaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'address'      => $this->address,
            'latitude'     => $this->latitude,
            'longitude'    => $this->longitude,
            'events_count' => $this->whenCounted('events'),
        ];
    }
}
