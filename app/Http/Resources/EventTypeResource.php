<?php

namespace App\Http\Resources;

use App\Models\EventType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Type d'événement (KAN-117) : nom, couleur (« #rrggbb »), `code` des types de départ (`repetition`, `messe`, `concert`,
 * `recollection`, `autre` ; null pour un type ajouté) et `hidden` (masqué : plus proposé pour un nouvel événement).
 *
 * @mixin EventType
 */
class EventTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'     => $this->id,
            'name'   => $this->name,
            'color'  => $this->color,
            'code'   => $this->code?->value,
            'hidden' => $this->hidden,
        ];
    }
}
