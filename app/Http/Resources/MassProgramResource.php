<?php

namespace App\Http\Resources;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Programme d'une messe (KAN-5, écran « Programme ») : la messe, ses parties numérotées dans l'ordre liturgique (nom, titre
 * du cantique ou `null`, résumé de l'ordre de chant, nombre de diapositives : 0 pour une partie ignorée par le PPTX), puis
 * les diapositives du PPTX dans l'ordre de projection (surtitre, lignes des paroles, taille en points). L'écran en affiche
 * la première en aperçu. `status` (KAN-110) : statut du programme. `uuid` (KAN-105) : l'adresse de la messe, qui est aussi le
 * lien public du programme ; l'écran le partage sans attendre de requête (le partage natif d'iOS exige d'être lancé par le
 * geste lui-même). `time` et `is_sunday_mass` (KAN-106) : heure (« HH:MM » ou null) et « Messe dominicale ».
 *
 * @property MassProgramDTO $resource
 */
class MassProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mass = $this->resource->mass;

        return [
            'id'                => $mass->id,
            'uuid'              => $mass->uuid,
            'date'              => $mass->date->toDateString(),
            'time'              => $mass->time,
            'is_sunday_mass'    => $mass->is_sunday_mass,
            'liturgical_name'   => $mass->liturgical_name,
            'prayer_cycle'      => $mass->prayer_cycle?->value,
            'liturgical_season' => $mass->liturgicalSeason()->value,
            'status'            => $mass->effectiveStatus()->value,
            // Tous les éléments, dans leur ordre (KAN-112) : type, « Projeter », nombre de diapositives, et la raison quand il
            // n'y en a aucune (`skip_reason` : `no_song`, `no_section`, `reading`, `not_projected`, `no_text`, `no_refrain`,
            // `not_projectable`)
            'parts'             => array_map(fn (MassProgramPartDTO $part) => [
                'id'           => $part->id,
                'number'       => $part->number,
                'name'         => $part->name,
                'kind'         => $part->kind->value,
                'projected'    => $part->projected,
                'song'         => $part->songId === null ? null : ['id' => $part->songId, 'title' => $part->songTitle,],
                'summary'      => $part->summary,
                'slides_count' => $part->slidesCount,
                'skip_reason'  => $part->skipReason?->value,
            ], $this->resource->parts),
            'slides'            => array_map(fn (MassProgramSlideDTO $slide) => [
                'part_id'   => $slide->partId,
                'label'     => $slide->label,
                'lines'     => $slide->lines,
                'font_size' => $slide->fontSize,
            ], $this->resource->slides),
        ];
    }
}
