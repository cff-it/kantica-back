<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideService;
use Illuminate\Support\Facades\DB;

// Suppression d'une diapositive (KAN-124 : « Supprimer » une diapositive retirée de la messe ; KAN-126 : toute diapositive,
// depuis les miniatures) : mise en corbeille, d'où « Annuler » la remet (RestoreMassSlideAction). Générée, elle ne revient pas
// seule tant que sa source est dans la messe. Renvoie les diapositives
readonly class DeleteMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideRepository $repository,
    ) {}

    public function __invoke(int $massId, string $slideUuid): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($massId, $slideUuid) {
            $this->repository->delete($this->slides->find($this->slides->synchronize($massId), $slideUuid)->slide);

            return $this->slides->synchronize($massId);
        });
    }
}
