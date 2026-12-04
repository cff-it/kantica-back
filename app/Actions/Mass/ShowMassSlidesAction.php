<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Services\MassSlideService;
use Illuminate\Support\Facades\DB;

// Diapositives d'une messe à l'ouverture de leur écran (KAN-124) : générées la première fois, puis mises à jour d'après la
// messe et enregistrées ; la corbeille qui ne bloque plus rien est vidée (« Annuler » ne remonte pas au-delà d'une ouverture)
readonly class ShowMassSlidesAction
{
    public function __construct(private MassSlideService $slides) {}

    public function __invoke(int $massId): MassSlideSyncDTO
    {
        return DB::transaction(fn () => $this->slides->synchronize($massId, purgeTrash: true));
    }
}
