<?php

namespace App\Http\Resources;

use App\Models\Libretto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un livret (KAN-96) : `/api/libretti` (avec `songs_count`) et les `libretti` d'un chant (liste, fiche, ajout,
 * modification), qui portent en plus la page du chant dans ce livret (`page`, de 1 à 9999).
 *
 * @property Libretto $resource
 */
class LibrettoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->resource->id,
            'name'        => $this->resource->name,
            'color'       => $this->resource->color,
            'page'        => $this->whenPivotLoaded('song_libretti', fn () => (int) $this->resource->pivot->page),
            'songs_count' => $this->whenCounted('songs'),
        ];
    }
}
