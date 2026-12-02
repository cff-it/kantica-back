<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Une ligne du répertoire (GET /api/songs, US-04) : ce que la liste affiche, rien de plus, dont les catégories (KAN-95 :
// `[{id, name, color, family, code}]`) et les pages dans les livrets (KAN-96 : `[{id, name, color, page}]`, dans l'ordre de
// l'écran « Livrets »). Le chant complet (notes, strophes, usage) reste servi par SongResource
class SongListItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'title'     => $this->title,
            'author'    => $this->author,
            'reference' => $this->reference,
            'categories' => SongCategoryResource::collection($this->whenLoaded('categories')),
            'libretti'   => LibrettoResource::collection($this->whenLoaded('libretti')),
        ];
    }
}
