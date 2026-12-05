<?php

namespace App\Repositories;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Models\MassSlide;
use Illuminate\Database\Eloquent\Collection;

// Diapositives enregistrées d'une messe (KAN-124). Chaque écriture se fait messe verrouillée (MassSlideService) : deux mises à
// jour des diapositives d'une même messe passent l'une après l'autre
class MassSlideRepository
{
    /**
     * Les diapositives de la messe, en corbeille comprises, dans leur ordre
     *
     * @return Collection<int, MassSlide>
     */
    public function allOfMass(int $massId): Collection
    {
        return MassSlide::withTrashed()
            ->where('mass_id', $massId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    // Une diapositive de la messe, en corbeille comprise (KAN-126 : « Annuler » une suppression) ; 404 sinon
    public function findOfMass(int $massId, string $uuid): MassSlide
    {
        return MassSlide::withTrashed()->where('mass_id', $massId)->where('uuid', $uuid)->firstOrFail();
    }

    // Enregistre une mise à jour (MassSlideSync) : retire pour de bon ce qu'elle retire, puis écrit les diapositives nouvelles
    // ou changées, rien d'autre
    public function save(MassSlideSyncDTO $sync): void
    {
        $purged = array_map(fn (MassSlide $slide) => $slide->id, $sync->purged);

        if ($purged !== []) {
            MassSlide::withTrashed()->whereKey($purged)->forceDelete();
        }

        foreach ($sync->states as $state) {
            if (!$state->slide->exists || $state->slide->isDirty()) {
                $state->slide->save();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MassSlide $slide, array $attributes): void
    {
        $slide->fill($attributes)->save();
    }

    // Mise en corbeille : une diapositive générée ne revient pas seule tant que sa source existe
    public function delete(MassSlide $slide): void
    {
        $slide->delete();
    }

    // Sortie de la corbeille (KAN-126), avec son contenu
    public function restore(MassSlide $slide): void
    {
        $slide->restore();
    }

    // « Réinitialiser les diapositives » : toutes retirées pour de bon, corbeille comprise
    public function deleteAllOfMass(int $massId): void
    {
        MassSlide::withTrashed()->where('mass_id', $massId)->forceDelete();
    }
}
