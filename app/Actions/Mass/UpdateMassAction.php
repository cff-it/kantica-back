<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;

// Modification d'une messe (KAN-21) : date, nom liturgique et cycle ; ses parties et sa composition ne changent pas. Ouverte
// aux trois rôles (MassPolicy::update, contrôlée par la route et UpdateMassRequest). Aucun écran ne l'appelle encore
readonly class UpdateMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId, MassDTO $dto): Mass
    {
        $mass = $this->masses->findById($massId);

        $this->masses->update($mass, [
            'date'            => $dto->date,
            'liturgical_name' => $dto->liturgicalName,
            'prayer_cycle'    => $dto->cycle,
        ]);

        return $mass;
    }
}
