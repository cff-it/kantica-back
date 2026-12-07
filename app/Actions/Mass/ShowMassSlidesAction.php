<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Services\MassSlideImageService;
use App\Services\MassSlideService;
use Illuminate\Support\Facades\DB;

// Diapositives d'une messe à l'ouverture de leur écran (KAN-124) : générées la première fois, puis mises à jour d'après la
// messe et enregistrées ; la corbeille qui ne bloque plus rien est vidée (« Annuler » ne remonte pas au-delà d'une ouverture),
// puis les images qu'aucune diapositive ne cite plus (KAN-127, MassSlideImageService::purgeUnused)
readonly class ShowMassSlidesAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideImageService $images,
    ) {}

    public function __invoke(int $massId): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($massId) {
            $sync = $this->slides->synchronize($massId, purgeTrash: true);
            $this->images->purgeUnused($massId);

            return $sync;
        });
    }
}
