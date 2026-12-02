<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Élément de la structure des messes (KAN-107) : libellé, type (`chant`, `lecture`, `priere`, `annonce`, `antienne`, `autre`),
// catégorie de l'ordinaire d'un chant (`{id, name}` ou null), « Dimanche seulement », et ce qu'il accepte : un chant
// (`allows_song`, toujours vrai pour un chant) et un texte (`allows_text`, toujours vrai pour un élément non chanté) ; la lecture
// du jour qu'il reçoit de l'AELF (`reading`, KAN-109 : `lecture_1`, `psaume`, `lecture_2`, `acclamation`, `evangile`, ou null)
class MassStructureElementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'label'       => $this->name,
            'kind'        => $this->kind->value,
            'category'    => $this->whenLoaded('category', fn () => $this->category === null
                ? null
                : ['id' => $this->category->id, 'name' => $this->category->name,]),
            'sunday_only' => $this->sunday_only,
            'allows_song' => $this->allows_song,
            'allows_text' => $this->allows_text,
            'reading'     => $this->reading?->value,
        ];
    }
}
