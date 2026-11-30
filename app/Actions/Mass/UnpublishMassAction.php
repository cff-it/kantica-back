<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Partage arrêté (KAN-11) : la messe redevient privée et son lien ne mène plus nulle part (404). Sans écran (aucune
// maquette) : la route existe pour l'API. Ouvert à tout membre validé, comme le partage
readonly class UnpublishMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): Mass
    {
        return DB::transaction(function () use ($massId) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $this->masses->unshare($mass);

            return $mass;
        });
    }
}
