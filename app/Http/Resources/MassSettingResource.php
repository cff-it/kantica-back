<?php

namespace App\Http\Resources;

use App\Models\MassSetting;
use App\Models\Song;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une messe chantée (KAN-99) : `/api/mass-settings` et la `mass_setting` d'un chant. `songs_count` et `songs` (`[{id,
 * title}]`, par titre) quand ils sont chargés : la liste et la fiche d'une messe chantée, la fiche d'un chant (les autres
 * chants du groupe).
 *
 * @property MassSetting $resource
 */
class MassSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->resource->id,
            'name'        => $this->resource->name,
            'composer'    => $this->resource->composer,
            'songs_count' => $this->whenCounted('songs'),
            'songs'       => $this->whenLoaded('songs', fn () => $this->resource->songs->map(fn (Song $song) => [
                'id'    => $song->id,
                'title' => $song->title,
            ])->values()->all()),
        ];
    }
}
