<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un événement de la liste (KAN-118), et le début de sa fiche : type, dates (UTC, ISO 8601 ; le front les lit à l'heure de
 * la chorale), lieu, statut (`upcoming`, `ongoing`, `finished`, `cancelled`) et, quand la liste ou la fiche l'a calculée,
 * la situation du membre connecté : `me.present` vaut vrai s'il est présent, faux une fois les présences saisies sans lui,
 * null sinon.
 *
 * @mixin Event
 */
class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'uuid'         => $this->uuid,
            'name'         => $this->name,
            'type'         => EventTypeResource::make($this->type),
            'date_start'   => $this->date_start->toIso8601String(),
            'date_end'     => $this->date_end?->toIso8601String(),
            'place'        => $this->place === null ? null : PlaceResource::make($this->place),
            'status'       => $this->status()->value,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'me'           => $this->when(
                array_key_exists('present_me', $this->resource->getAttributes()),
                fn () => ['present' => $this->presentMe(),],
            ),
        ];
    }

    private function presentMe(): ?bool
    {
        if ($this->resource->getAttribute('present_me')) {
            return true;
        }

        return $this->attendances_recorded_at === null ? null : false;
    }
}
