<?php

namespace App\Http\Resources;

use App\Models\MassSong;
use App\Models\MassSongSection;
use App\Support\SectionOrderSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Partie d'une messe composée (KAN-7, KAN-17) : son type (Entrée, Kyrie…), son cantique (un seul, ou null) avec ses
// sections dans l'ordre du répertoire et ses thèmes, l'ordre de chant (`order`, chaque élément renvoie à une section du
// cantique, cochée ou non) et son résumé (« R · C1 · R · C2 »)
class MassPartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'type'    => $this->whenLoaded('type', fn () => [
                'id'   => $this->type->id,
                'name' => $this->type->name,
            ]),
            // `when` plutôt que `whenLoaded` : celui-ci renvoie `null` pour une partie vide, sans appeler la fonction, alors que
            // l'ordre d'une partie vide est une liste vide
            'song'    => $this->when($this->relationLoaded('massSong'), fn () => $this->massSong === null
                ? null
                : SongResource::make($this->massSong->song)),
            'order'   => $this->when($this->relationLoaded('massSong'), fn () => $this->order($this->massSong)),
            'summary' => $this->when($this->relationLoaded('massSong'), fn () => $this->massSong === null
                ? null
                : SectionOrderSummary::of($this->massSong->song->sections, $this->massSong->sections)),
        ];
    }

    /**
     * @return list<array{section_id: int, selected: bool}>
     */
    private function order(?MassSong $massSong): array
    {
        if ($massSong === null) {
            return [];
        }

        return $massSong->sections
            ->map(fn (MassSongSection $item) => [
                'section_id' => $item->song_section_id,
                'selected'   => $item->selected,
            ])
            ->values()
            ->all();
    }
}
