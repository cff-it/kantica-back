<?php

namespace App\Http\Resources;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use App\Enums\MassStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Programme d'une messe (KAN-5, écran « Programme ») : la messe, ses parties numérotées dans l'ordre liturgique (nom, titre
 * du cantique ou `null`, résumé de l'ordre de chant, nombre de diapositives : 0 pour une partie ignorée par le PPTX), puis
 * les diapositives du PPTX dans l'ordre de projection (surtitre, lignes des paroles, taille en points). L'écran en affiche
 * la première en aperçu. `status` (KAN-110) : statut du programme. `share_token` (KAN-11) : le jeton du lien public, `null`
 * pour un brouillon ; l'écran partage alors le lien sans attendre de requête (le partage natif d'iOS exige d'être lancé par le
 * geste lui-même).
 *
 * @property MassProgramDTO $resource
 */
class MassProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mass = $this->resource->mass;
        $status = $mass->effectiveStatus();

        return [
            'id'                => $mass->id,
            'date'              => $mass->date->toDateString(),
            'liturgical_name'   => $mass->liturgical_name,
            'prayer_cycle'      => $mass->prayer_cycle?->value,
            'liturgical_season' => $mass->liturgicalSeason()->value,
            'status'            => $status->value,
            'share_token'       => $status === MassStatus::Draft ? null : $mass->share_token,
            'parts'             => array_map(fn (MassProgramPartDTO $part) => [
                'id'           => $part->id,
                'number'       => $part->number,
                'name'         => $part->name,
                'song'         => $part->songId === null ? null : ['id' => $part->songId, 'title' => $part->songTitle,],
                'summary'      => $part->summary,
                'slides_count' => $part->slidesCount,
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
