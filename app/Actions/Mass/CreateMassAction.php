<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\CreatedMassDTO;
use App\DTOs\Mass\MassDTO;
use App\Models\User;
use App\Repositories\ChoirSettingRepository;
use App\Repositories\MassRepository;
use App\Services\MassReadingsService;
use App\Support\LiturgicalCalendar;
use Illuminate\Support\Facades\DB;

// Nouvelle messe (KAN-21, US-16) : créée avec la copie de la structure des messes (KAN-107), éléments vides dans leur ordre,
// prêts pour la composition (KAN-7), et son programme en brouillon (KAN-110, valeur par défaut de la base). Son créateur est
// gardé : lui et l'admin peuvent la supprimer (MassPolicy::delete).
//
// Heure (KAN-106) : celle envoyée (null : sans heure), sinon l'heure habituelle des messes de la chorale (réglage, null tant
// qu'elle n'est pas réglée). « Messe dominicale » : la case envoyée, sinon un dimanche ou un samedi soir ; seule une messe
// dominicale reçoit les éléments « Dimanche seulement » de la structure (Gloria, 2e lecture, Credo).
//
// Lectures du jour (KAN-109) : récupérées de l'AELF une fois la messe enregistrée, hors de la transaction. Si l'AELF ne répond
// pas, la messe existe quand même : l'issue est rendue avec elle, et l'écran propose de réessayer
readonly class CreateMassAction
{
    public function __construct(
        private MassRepository $masses,
        private ChoirSettingRepository $settings,
        private MassReadingsService $readings,
    ) {}

    public function __invoke(MassDTO $dto, User $creator): CreatedMassDTO
    {
        $time = $dto->setsTime ? $dto->time : $this->settings->massTime();
        $isSundayMass = $dto->isSundayMass ?? LiturgicalCalendar::isSundayMassByDefault($dto->date, $time);

        $mass = DB::transaction(function () use ($dto, $creator, $time, $isSundayMass) {
            $mass = $this->masses->create([
                'date'            => $dto->date,
                'time'            => $time,
                'is_sunday_mass'  => $isSundayMass,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                'created_by'      => $creator->id,
            ]);

            $this->masses->createParts($mass, $isSundayMass);

            return $mass;
        });
        $readings = $this->readings->tryFill($mass->id);

        // Relue pour la réponse : valeurs par défaut de la base (`status`), éléments dans l'ordre, lectures copiées
        return new CreatedMassDTO($this->masses->findWithParts($mass->id), $readings);
    }
}
