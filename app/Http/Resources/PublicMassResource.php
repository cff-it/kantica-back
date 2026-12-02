<?php

namespace App\Http\Resources;

use App\DTOs\Mass\PublicMassDTO;
use App\DTOs\Mass\PublicMassPartDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Programme public d'une messe (KAN-11, maquette 06-Programme-public) : date, heure (KAN-106, « HH:MM » ou null), nom
 * liturgique, temps et cycle, puis les parties chantées (nom, titre du chant) et les lectures du jour (KAN-109 : référence et
 * titre, sans texte), dans l'ordre. Rien d'autre : ni identifiant de la messe, ni créateur, ni données des membres.
 * L'identifiant de chaque partie sert au lien « Paroles ».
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
            // `title` : le chant projeté (lien « Paroles »), ou null ; `reference` et `reading_title` : la lecture du jour (KAN-109,
            // le refrain pour le psaume), ou null
            // Déroulé complet (KAN-111) : `kind` ; `author` et `sections` du chant projeté (paroles cochées dans l'ordre de chant,
            // `[]` sans chant) ; `text` d'une annonce ou d'une prière (null sinon : le texte d'une lecture reste aux membres)
            'parts'             => array_map(fn (PublicMassPartDTO $part) => [
                'id'            => $part->id,
                'name'          => $part->name,
                'kind'          => $part->kind->value,
                'title'         => $part->songTitle,
                'author'        => $part->songAuthor,
                'sections'      => $part->sections,
                'reference'     => $part->reference,
                'reading_title' => $part->readingTitle,
                'text'          => $part->text,
            ], $this->resource->parts),
        ];
    }
}
