<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Élément retiré d'une messe (KAN-107), avec son chant et son ordre de chant ; les autres gardent leur ordre, renumérotés. La
// messe est verrouillée, comme pour un ajout ou un déplacement. La structure n'est pas touchée. Renvoie la messe composée
readonly class RemoveMassPartAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId, int $partId): Mass
    {
        DB::transaction(function () use ($massId, $partId) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $this->masses->deletePart($this->masses->findPartOfMassForUpdate($mass->id, $partId));
            $this->masses->setPartPositions($mass->id, $this->masses->partIds($mass->id));
        });

        return $this->masses->findWithComposition($massId);
    }
}
