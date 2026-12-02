<?php

namespace App\Http\Resources;

use App\Models\MassSong;
use App\Models\MassSongSection;
use App\Support\SectionOrderSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Élément d'une messe composée (KAN-7, KAN-17 ; KAN-107) : sa place, son libellé (« Chant d'entrée », « 1re lecture »), son
// type (`chant`, `lecture`, `priere`, `annonce`, `antienne`, `autre`), la catégorie de l'ordinaire d'un chant, ce qu'il
// accepte (`allows_song`, `allows_text`) et son texte ; puis son chant (un seul, ou null) avec ses strophes dans l'ordre du
// répertoire et ses catégories, l'ordre de chant (`order`, chaque entrée renvoie à une strophe du chant, cochée ou non) et
// son résumé (« R · C1 · R · C2 »)
class MassPartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'position'    => $this->position,
            'label'       => $this->label,
            'kind'        => $this->kind->value,
            'category_id' => $this->song_category_id,
            'allows_song' => $this->allows_song,
            'allows_text' => $this->allows_text,
            'text'        => $this->text,
            // Lecture du jour (KAN-109) : laquelle l'élément reçoit de l'AELF (`lecture_1`, `psaume`, `lecture_2`,
            // `acclamation`, `evangile`, ou null), sa référence (« Is 40, 1-5.9-11 ») et son titre (le refrain pour le psaume)
            // « Projeter » (KAN-112) : une annonce, une prière ou une antienne a ses diapositives
            'projected'   => $this->projected,
            'reading'     => $this->reading?->value,
            'reference'   => $this->reference,
            'title'       => $this->title,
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
