<?php

namespace App\Http\Resources;

use App\Models\SongCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une catégorie de chants (KAN-95) : `/api/song-categories` et les `categories` d'un chant (liste, fiche, ajout,
 * modification, composition d'une messe). `family` : `season`, `ordinary` ou `theme` ; `code` : celui de LiturgicalSeason
 * pour un temps liturgique, null sinon ; `songs_count` : seulement dans la liste des catégories.
 *
 * @property SongCategory $resource
 */
class SongCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->resource->id,
            'name'        => $this->resource->name,
            'color'       => $this->resource->color,
            'family'      => $this->resource->family,
            'code'        => $this->resource->code,
            'songs_count' => $this->whenCounted('songs'),
        ];
    }
}
