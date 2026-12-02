<?php

namespace App\Http\Resources;

use App\Enums\SongLinkKind;
use App\Support\SongScoreUrl;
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
            // Nom usuel qui a fait trouver le chant (KAN-98, posé par ListSongsAction pendant une recherche) : la liste
            // l'affiche sous le titre ; null quand le titre ou l'auteur suffisent, ou sans recherche
            'matched_alias' => $this->resource->getAttribute('matched_alias'),
            // Où la recherche a trouvé le chant (KAN-101, posé par ListSongsAction) : `found_in` (title, alias, page, author,
            // reference, category, libretto, mass_setting, lyrics) et `excerpt`, l'extrait des paroles quand il a fallu les
            // chercher ; null sans recherche
            'match' => $this->resource->getAttribute('search_match'),
            'categories' => SongCategoryResource::collection($this->whenLoaded('categories')),
            'libretti'   => LibrettoResource::collection($this->whenLoaded('libretti')),
            // Boutons rapides (KAN-100) : « Écouter » ouvre le premier lien, « Partition » la première partition visible (jamais
            // une masquée, même pour l'admin) ; null sans lien ou sans partition
            'first_link'  => $this->whenLoaded('links', fn () => $this->firstLink()),
            'first_score' => $this->whenLoaded('scores', fn () => $this->firstScore()),
            'mass_setting' => $this->whenLoaded(
                'massSetting',
                fn () => $this->massSetting === null ? null : MassSettingResource::make($this->massSetting),
            ),
        ];
    }

    /**
     * @return array{url: string, type: string}|null
     */
    private function firstLink(): ?array
    {
        $link = $this->links->first();

        return $link === null ? null : ['url' => $link->url, 'type' => SongLinkKind::fromUrl($link->url)->value,];
    }

    /**
     * @return array{id: int, name: string, url: string}|null
     */
    private function firstScore(): ?array
    {
        $score = $this->scores->first(fn ($score) => !$score->is_masked);

        return $score === null ? null : [
            'id'   => $score->id,
            'name' => $score->original_name,
            'url'  => SongScoreUrl::for($score, false),
        ];
    }
}
