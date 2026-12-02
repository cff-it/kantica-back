<?php

namespace App\Actions\Liturgy;

use App\Repositories\ChoirSettingRepository;
use App\Services\AelfService;
use App\Support\LiturgicalCalendar;
use Carbon\CarbonImmutable;

// Jour liturgique d'une date selon l'AELF (KAN-109) : le nom proposé pour une nouvelle messe, dans le calendrier de la chorale.
// Une messe dominicale du samedi prend le nom du dimanche, comme ses lectures. AelfUnavailableException (503) si l'AELF ne
// répond pas : l'écran garde alors le nom saisi
readonly class ShowLiturgicalDayAction
{
    public function __construct(private AelfService $aelf, private ChoirSettingRepository $settings) {}

    /**
     * @return array{date: string, name: string|null}
     */
    public function __invoke(CarbonImmutable $date, bool $isSundayMass): array
    {
        $day = LiturgicalCalendar::readingsDate($date, $isSundayMass);

        return [
            'date' => $day->toDateString(),
            'name' => $this->aelf->day($day, $this->settings->aelfZone())->name,
        ];
    }
}
