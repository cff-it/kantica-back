<?php

namespace App\Http\Resources;

use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\PublicMassDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Programme public d'une messe (KAN-11, maquette 06-Programme-public) : date, heure (KAN-106, « HH:MM » ou null), nom
 * liturgique, temps et cycle, puis les parties
 * chantées (nom, titre du cantique), dans l'ordre. Rien d'autre : ni identifiant de la messe, ni créateur, ni données des
 * membres. L'identifiant de chaque partie sert au lien « Paroles ».
 *
 * @property PublicMassDTO $resource
 */
class PublicMassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mass = $this->resource->mass;

        return [
            'date'              => $mass->date->toDateString(),
            'time'              => $mass->time,
            'liturgical_name'   => $mass->liturgical_name,
            'prayer_cycle'      => $mass->prayer_cycle?->value,
            'liturgical_season' => $mass->liturgicalSeason()->value,
            'parts'             => array_map(fn (MassProgramPartDTO $part) => [
                'id'    => $part->id,
                'name'  => $part->name,
                'title' => $part->songTitle,
            ], $this->resource->parts),
        ];
    }
}
