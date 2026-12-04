<?php

namespace App\Http\Resources;

use App\Enums\SongLinkKind;
use App\Models\Song;
use App\Models\SongLink;
use App\Models\SongScore;
use App\Models\SongSection;
use App\Support\SectionLabels;
use App\Support\VerseNumbering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'uuid'       => $this->uuid,
            'title'      => $this->title,
            'author'     => $this->author,
            'reference'  => $this->reference,
            'notes'      => $this->notes,
            // Noms usuels (KAN-98), dans l'ordre de saisie : « Aussi appelé » sur la fiche, relus par le formulaire
            'aliases'    => $this->aliases ?? [],
            // Catégories (KAN-95) : `[{id, name, color, family, code}]`, dans l'ordre de l'écran « Catégories »
            'categories' => SongCategoryResource::collection($this->whenLoaded('categories')),
            // Livrets (KAN-96) : `[{id, name, color, page}]`, dans l'ordre de l'écran « Livrets »
            'libretti'   => LibrettoResource::collection($this->whenLoaded('libretti')),
            // Messe chantée (KAN-99) : `{id, name, composer}` ou null ; avec ses chants (`songs`) sur la fiche
            'mass_setting' => $this->whenLoaded(
                'massSetting',
                fn () => $this->massSetting === null ? null : MassSettingResource::make($this->massSetting),
            ),
            // Liens (KAN-100) : `[{id, url, type}]`, `type` « youtube » ou « autre », déduit de l'adresse
            'links'      => $this->whenLoaded('links', fn () => $this->links->map(fn (SongLink $link) => [
                'id'   => $link->id,
                'url'  => $link->url,
                'type' => SongLinkKind::fromUrl($link->url)->value,
            ])->values()->all()),
            // Partitions (KAN-100) : toutes pour qui a le droit « déposer des partitions » (masquées comprises, `is_masked`,
            // KAN-114 ; avant, l'admin), les autres pour les autres comptes
            'scores'     => $this->whenLoaded('scores', fn () => SongScoreResource::collection(
                $this->scores->filter(fn (SongScore $score) => !$score->is_masked || $this->viewerManagesScores($request))->values(),
            )),
            'sections'   => $this->whenLoaded('sections', fn () => $this->sectionsInOrder()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }

    // Qui peut déposer des partitions voit les partitions masquées ; la ressource peut être servie hors d'une route protégée
    // (aucun droit alors)
    private function viewerManagesScores(Request $request): bool
    {
        return $request->user()?->can('manageScores', Song::class) ?? false;
    }

    /**
     * Strophes dans l'ordre de saisie. `number` est le numéro saisi (Couplet 1, 2, 3) : null s'il n'y en a pas ; c'est
     * lui que relit le formulaire de modification, comme `label` (libellé saisi d'une strophe « autre », KAN-97).
     * `display_number` est le numéro affiché : le numéro saisi, sinon la suite du couplet précédent, ou du refrain
     * précédent quand il y en a plusieurs (voir VerseNumbering). `display_label` est le libellé affiché au-dessus de la
     * strophe : « Couplet 2 », « Refrain », « Pont » (voir SectionLabels).
     *
     * @return list<array<string, mixed>>
     */
    private function sectionsInOrder(): array
    {
        $sections = $this->sections->values();
        $displayNumbers = VerseNumbering::displayNumbers($sections);
        $displayLabels = SectionLabels::of($sections);

        return $sections->map(fn (SongSection $section, int $index) => [
            'id'             => $section->id,
            'uuid'           => $section->uuid,
            'type'           => $section->type,
            'label'          => $section->label,
            'number'         => $section->number,
            'display_number' => $displayNumbers[$index],
            'display_label'  => $displayLabels[$index],
            'text'           => $section->lyrics,
            'position'       => $section->position,
        ])->all();
    }
}
