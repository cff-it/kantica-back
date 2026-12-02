<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\Models\Mass;
use App\Models\User;
use App\Repositories\ChoirSettingRepository;
use App\Repositories\MassRepository;
use App\Support\LiturgicalCalendar;
use Illuminate\Support\Facades\DB;

// Nouvelle messe (KAN-21, US-16) : créée avec la copie de la structure des messes (KAN-107), éléments vides dans leur ordre,
// prêts pour la composition (KAN-7), et son programme en brouillon (KAN-110, valeur par défaut de la base). Son créateur est
// gardé : lui et l'admin peuvent la supprimer (MassPolicy::delete).
//
// Heure (KAN-106) : celle envoyée (null : sans heure), sinon l'heure habituelle des messes de la chorale (réglage, null tant
// qu'elle n'est pas réglée). « Messe dominicale » : la case envoyée, sinon un dimanche ou un samedi soir ; seule une messe
// dominicale reçoit les éléments « Dimanche seulement » de la structure (Gloria, 2e lecture, Credo)
readonly class CreateMassAction
{
    public function __construct(private MassRepository $masses, private ChoirSettingRepository $settings) {}

    public function __invoke(MassDTO $dto, User $creator): Mass
    {
        $time = $dto->setsTime ? $dto->time : $this->settings->massTime();
        $isSundayMass = $dto->isSundayMass ?? LiturgicalCalendar::isSundayMassByDefault($dto->date, $time);

        return DB::transaction(function () use ($dto, $creator, $time, $isSundayMass) {
            $mass = $this->masses->create([
                'date'            => $dto->date,
                'time'            => $time,
                'is_sunday_mass'  => $isSundayMass,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                'created_by'      => $creator->id,
            ]);

            $this->masses->createParts($mass, $isSundayMass);

            // Relue pour la réponse : valeurs par défaut de la base (`status`) et parties dans l'ordre
            return $this->masses->findWithParts($mass->id);
        });
    }
}
