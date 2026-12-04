<?php

namespace App\Http\Resources;

use App\Models\Song;
use App\Models\SongScore;
use App\Support\SongScoreUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une partition (KAN-100) : `name` (nom du fichier déposé), `mime`, `size` (octets), `is_masked`, et `url`, l'adresse
 * signée qui l'ouvre dans un nouvel onglet (voir SongScoreUrl), émise pour l'admin (10 minutes) quand la partition est
 * masquée et que le compte connecté a le droit « déposer des partitions » (KAN-114 ; avant, l'admin).
 *
 * @property SongScore $resource
 */
class SongScoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->resource->id,
            'name'      => $this->resource->original_name,
            'mime'      => $this->resource->mime,
            'size'      => $this->resource->size,
            'is_masked' => $this->resource->is_masked,
            'url'       => SongScoreUrl::for($this->resource, $request->user()?->can('manageScores', Song::class) ?? false),
        ];
    }
}
