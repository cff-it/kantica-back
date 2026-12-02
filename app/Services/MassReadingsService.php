<?php

namespace App\Services;

use App\Enums\MassReadingsStatus;
use App\Exceptions\AelfUnavailableException;
use App\Repositories\ChoirSettingRepository;
use App\Repositories\MassRepository;
use App\Support\LiturgicalCalendar;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lectures du jour d'une messe (KAN-109), récupérées de l'AELF et copiées dans ses éléments : chaque élément qui reçoit une
 * lecture (`mass_parts.reading`) prend sa référence, son titre et son texte ; une lecture absente ce jour-là vide l'élément
 * qui l'attendait (une 2e lecture un jour de semaine). Le programme ne dépend plus de l'AELF ensuite.
 *
 * Le jour des lectures est celui de la messe, ou le dimanche pour une messe dominicale du samedi ; le calendrier est celui de
 * la chorale (`aelf_zone`). L'appel à l'AELF se fait hors de toute transaction ; l'écriture verrouille la messe, puis ses
 * éléments. La messe y est relue : si sa date ou sa case « Messe dominicale » ont changé pendant l'appel (`PUT
 * /masses/{mass}`) au point de changer le jour des lectures, rien n'est écrit (`Outdated`), plutôt que les lectures d'un autre
 * jour (revue de la PR). Deux récupérations simultanées passent l'une après l'autre.
 */
class MassReadingsService
{
    public function __construct(
        private MassRepository $masses,
        private ChoirSettingRepository $settings,
        private AelfService $aelf,
    ) {}

    // Lève AelfUnavailableException quand l'AELF ne répond pas
    public function fill(int $massId): MassReadingsStatus
    {
        $mass = $this->masses->findById($massId);

        if (!$this->masses->hasReadingParts($massId)) {
            return MassReadingsStatus::NotNeeded;
        }

        $date = LiturgicalCalendar::readingsDate($mass->date, $mass->is_sunday_mass);
        $day = $this->aelf->day($date, $this->settings->aelfZone());

        if ($day->readings === []) {
            return MassReadingsStatus::Missing;
        }

        return DB::transaction(function () use ($massId, $date, $day) {
            $locked = $this->masses->findByIdForUpdate($massId);

            if (!LiturgicalCalendar::readingsDate($locked->date, $locked->is_sunday_mass)->isSameDay($date)) {
                return MassReadingsStatus::Outdated;
            }

            foreach ($this->masses->readingPartsForUpdate($massId) as $part) {
                $this->masses->setReading($part, $day->readings[$part->reading->value] ?? null);
            }

            return MassReadingsStatus::Fetched;
        });
    }

    // Même chose, sans lever : à la création, à la duplication et au changement de date, la messe est déjà enregistrée, et
    // l'écran propose de réessayer quand l'AELF n'a pas répondu. Toute autre erreur (base, réponse inattendue) est journalisée
    // et donne le même statut : une erreur 500 ferait croire à un échec, et un nouvel essai du client créerait un doublon
    // (revue de la PR)
    public function tryFill(int $massId): MassReadingsStatus
    {
        try {
            return $this->fill($massId);
        } catch (AelfUnavailableException) {
            return MassReadingsStatus::Unavailable;
        } catch (Throwable $exception) {
            report($exception);

            return MassReadingsStatus::Unavailable;
        }
    }
}
