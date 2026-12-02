<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\DTOs\Mass\UpdatedMassDTO;
use App\Repositories\MassRepository;
use App\Services\MassReadingsService;
use App\Support\LiturgicalCalendar;
use Illuminate\Support\Facades\DB;

// Modification d'une messe (KAN-21) : date, nom liturgique et cycle ; heure et « Messe dominicale » (KAN-106) quand la
// requête les porte, sinon inchangées. Ses éléments et sa composition ne changent pas, même quand la case change : on ajoute
// ou retire un élément à la main (KAN-107). Ouverte aux trois rôles (MassPolicy::update, contrôlée par la route et
// UpdateMassRequest). Aucun écran ne l'appelle encore
//
// Lectures du jour (KAN-109) : quand la date ou la case changent le jour des lectures, celles de l'ancien jour sont vidées
// dans la même transaction, puis récupérées pour le nouveau jour, hors transaction ; la réponse en donne l'issue
// (`meta.readings`), comme la création. Si l'AELF ne répond pas, les éléments restent vides plutôt que de montrer, jusque sur
// le programme public, les lectures d'un autre jour ; un texte retouché à la main l'était pour l'ancien jour (revue de la PR)
readonly class UpdateMassAction
{
    public function __construct(private MassRepository $masses, private MassReadingsService $readings) {}

    public function __invoke(int $massId, MassDTO $dto): UpdatedMassDTO
    {
        $readingsDayChanged = DB::transaction(function () use ($massId, $dto) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $before = LiturgicalCalendar::readingsDate($mass->date, $mass->is_sunday_mass);

            $this->masses->update($mass, [
                'date'            => $dto->date,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                ...($dto->setsTime ? ['time' => $dto->time,] : []),
                ...($dto->isSundayMass === null ? [] : ['is_sunday_mass' => $dto->isSundayMass,]),
            ]);

            if (LiturgicalCalendar::readingsDate($mass->date, $mass->is_sunday_mass)->isSameDay($before)) {
                return false;
            }

            foreach ($this->masses->readingPartsForUpdate($massId) as $part) {
                $this->masses->setReading($part, null);
            }

            return true;
        });

        return new UpdatedMassDTO(
            $this->masses->findById($massId),
            $readingsDayChanged ? $this->readings->tryFill($massId) : null,
        );
    }
}
