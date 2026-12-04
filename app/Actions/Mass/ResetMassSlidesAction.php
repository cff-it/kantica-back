<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideService;
use Illuminate\Support\Facades\DB;

// « Réinitialiser les diapositives » (KAN-124) : retouches, ajouts, suppressions et déplacements oubliés, les diapositives
// repartent du programme de la messe. Le front demande d'abord confirmation. Renvoie les diapositives
readonly class ResetMassSlidesAction
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideService $slides,
        private MassSlideRepository $repository,
    ) {}

    public function __invoke(int $massId): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($massId) {
            $this->masses->findByIdForUpdate($massId);
            $this->repository->deleteAllOfMass($massId);

            return $this->slides->synchronize($massId);
        });
    }
}
