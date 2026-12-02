<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;

// Modification d'une messe (KAN-21) : date, nom liturgique et cycle ; heure et « Messe dominicale » (KAN-106) quand la
// requête les porte, sinon inchangées. Ses éléments et sa composition ne changent pas, même quand la case change : on ajoute
// ou retire un élément à la main (KAN-107). Ouverte aux trois rôles (MassPolicy::update, contrôlée par la route et
// UpdateMassRequest). Aucun écran ne l'appelle encore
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
            ...($dto->setsTime ? ['time' => $dto->time,] : []),
            ...($dto->isSundayMass === null ? [] : ['is_sunday_mass' => $dto->isSundayMass,]),
        ]);

        return $mass;
    }
}
