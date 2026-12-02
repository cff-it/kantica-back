<?php

namespace App\Actions\Mass;

use App\Enums\MassStatus;
use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Statut du programme d'une messe (KAN-110) : « Prête » le rend lisible par son lien (avec un lien créé s'il n'en a pas),
// « Brouillon » le cache au public. Ouvert à toute personne qui peut modifier la messe (décision du cadrage, MassPolicy::update
// sur la route). La messe est verrouillée : deux changements simultanés passent l'un après l'autre
readonly class SetMassStatusAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId, MassStatus $status): Mass
    {
        return DB::transaction(function () use ($massId, $status) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $this->masses->setStatus($mass, $status);

            return $mass;
        });
    }
}
