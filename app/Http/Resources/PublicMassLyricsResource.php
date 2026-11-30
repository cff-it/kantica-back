<?php

namespace App\Http\Resources;

use App\DTOs\Mass\PublicLyricsDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Paroles d'un cantique d'une messe publique (KAN-11) : la partie, le titre et l'auteur du cantique, puis les sections
 * chantées dans l'ordre de la messe (`type` : couplet, refrain ou pont ; `number` : numéro de la pastille d'un couplet).
 *
 * @property PublicLyricsDTO $resource
 */
class PublicMassLyricsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'part'     => ['id' => $this->resource->partId, 'name' => $this->resource->partName,],
            'song'     => ['title' => $this->resource->songTitle, 'author' => $this->resource->songAuthor,],
            'sections' => $this->resource->sections,
        ];
    }
}
