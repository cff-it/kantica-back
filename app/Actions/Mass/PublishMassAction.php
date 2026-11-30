<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Partage du programme d'une messe (KAN-11, US-22) : la messe devient publique et reçoit son lien (jeton), le même à chaque
// partage tant qu'il n'est pas arrêté. Ouvert à tout membre validé (décision du cadrage, MassPolicy::update sur la route).
// La messe est verrouillée : deux partages simultanés donnent le même jeton
readonly class PublishMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): Mass
    {
        return DB::transaction(function () use ($massId) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $this->masses->share($mass);

            return $mass;
        });
    }
}
