<?php

namespace App\Http\Resources;

use App\Models\SongTheme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un thème liturgique (KAN-23) : `/api/liturgical-themes` et les `themes` d'un cantique (liste, fiche, ajout,
 * modification). `color` est la couleur choisie par l'admin, au format « #rrggbb ».
 *
 * @property SongTheme $resource
 */
class LiturgicalThemeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'    => $this->resource->id,
            'name'  => $this->resource->name,
            'color' => $this->resource->color,
        ];
    }
}
