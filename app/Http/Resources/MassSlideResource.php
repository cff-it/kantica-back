<?php

namespace App\Http\Resources;

use App\DTOs\Mass\MassSlideStateDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une diapositive enregistrée d'une messe (KAN-124), dans l'ordre du diaporama : `uuid`, `origin` (`generated` ou `added`),
 * `part_id` (l'élément de la messe d'une diapositive générée, `null` sinon), `retouched`, `status` (`outdated` : « À mettre à
 * jour », `removed` : « Retirée de la messe », `null` : rien en attente) et `objects` (SlideTemplate).
 *
 * @property MassSlideStateDTO $resource
 */
class MassSlideResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $slide = $this->resource->slide;

        return [
            'uuid'      => $slide->uuid,
            'origin'    => $slide->origin->value,
            'part_id'   => $slide->mass_part_id,
            'retouched' => $slide->retouched,
            'status'    => $this->resource->status?->value,
            'objects'   => $slide->objects,
        ];
    }
}
