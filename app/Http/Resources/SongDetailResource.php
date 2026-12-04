<?php

namespace App\Http\Resources;

use App\DTOs\Song\SongDetailDTO;
use App\DTOs\Song\SongUseDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le cantique de SongResource avec son historique d'usage (`GET /api/songs/{song}`), jamais renvoyé par la liste, par
 * l'ajout ni par la modification.
 *
 * `usage.times_sung` : nombre de fois où le cantique a été chanté. `usage.history` : les utilisations les plus récentes,
 * de la plus récente à la plus ancienne ; `usage.last_sung` en est le premier élément (null si jamais chanté).
 * `occasion` est le nom liturgique de la messe (null s'il n'est pas renseigné), `part` la partie de la messe.
 *
 * `can.update` : le compte connecté peut modifier le cantique (SongPolicy::update, admin seulement). La fiche (KAN-25)
 * s'en sert pour afficher ou masquer le crayon de modification ; la vraie barrière reste la Policy de `PUT /songs/{song}`.
 *
 * @property SongDetailDTO $resource
 */
class SongDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $song = $this->resource->song;
        $usage = $this->resource->usage;

        return [
            ...SongResource::make($song)->resolve($request),
            'usage' => [
                'times_sung' => $usage->timesSung,
                'last_sung'  => $usage->lastSung ? $this->entry($usage->lastSung) : null,
                'history'    => array_map(fn (SongUseDTO $use) => $this->entry($use), $usage->history),
            ],
            // La route exige un compte connecté ; sans compte (ressource sérialisée ailleurs), aucun droit. `update` : droit
            // « gérer le répertoire » ; `manage_scores` : droit « déposer des partitions » (KAN-114)
            'can' => [
                'update'        => $request->user()?->can('update', $song) ?? false,
                'manage_scores' => $request->user()?->can('manageScores', $song) ?? false,
            ],
        ];
    }

    /**
     * @return array{mass_id: int, date: string, occasion: string|null, part: string}
     */
    private function entry(SongUseDTO $use): array
    {
        return [
            'mass_id'  => $use->massId,
            'date'     => $use->date,
            'occasion' => $use->occasion,
            'part'     => $use->part,
        ];
    }
}
