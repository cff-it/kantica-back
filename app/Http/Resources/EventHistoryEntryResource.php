<?php

namespace App\Http\Resources;

use App\Models\EventHistoryEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une ligne de l'historique d'un événement (KAN-123) : son type, l'instant, l'auteur et la personne concernée (noms figés à
 * l'écriture ; null pour une saisie des présences), puis chaque valeur avant et après (`old` à null pour une valeur qui
 * n'existait pas).
 *
 * @mixin EventHistoryEntry
 */
class EventHistoryEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'type'       => $this->type->value,
            'created_at' => $this->created_at->toIso8601String(),
            'author'     => $this->author_name,
            'subject'    => $this->subject_name,
            'lines'      => $this->lines,
        ];
    }
}
