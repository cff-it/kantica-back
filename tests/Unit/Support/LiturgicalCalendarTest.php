<?php

namespace Tests\Unit\Support;

use App\Enums\LiturgicalSeason;
use App\Support\LiturgicalCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Temps liturgique d'une date (KAN-21) : badge « Temps » de la liste des messes, calculé d'après la date
class LiturgicalCalendarTest extends TestCase
{
    #[DataProvider('dates')]
    public function test_each_date_gets_its_liturgical_season(string $date, LiturgicalSeason $expected): void
    {
        $this->assertSame($expected, LiturgicalCalendar::seasonOf(CarbonImmutable::parse($date)));
    }

    /**
     * @return array<string, array{string, LiturgicalSeason}>
     */
    public static function dates(): array
    {
        return [
            // Maquettes 05-Messes-et-PPTX : dimanches du temps ordinaire puis de l'Avent, à l'automne 2026
            '30e dimanche du temps ordinaire 2026' => ['2026-10-25', LiturgicalSeason::Ordinary,],
            '33e dimanche du temps ordinaire 2026' => ['2026-11-15', LiturgicalSeason::Ordinary,],
            '1er dimanche de l\'Avent 2026'        => ['2026-11-29', LiturgicalSeason::Advent,],
            '2e dimanche de l\'Avent 2026'         => ['2026-12-06', LiturgicalSeason::Advent,],
            // Les fêtes (« Fête » sur les maquettes) prennent le temps de leur date
            'Toussaint 2026'                       => ['2026-11-01', LiturgicalSeason::Ordinary,],
            'Christ Roi 2026'                      => ['2026-11-22', LiturgicalSeason::Ordinary,],
            // Avent et Noël
            'veille du 1er dimanche de l\'Avent'   => ['2026-11-28', LiturgicalSeason::Ordinary,],
            '1er dimanche de l\'Avent un 3 décembre' => ['2023-12-03', LiturgicalSeason::Advent,],
            'veille de l\'Avent un 2 décembre'     => ['2023-12-02', LiturgicalSeason::Ordinary,],
            '24 décembre'                          => ['2026-12-24', LiturgicalSeason::Advent,],
            'Noël'                                 => ['2026-12-25', LiturgicalSeason::Christmas,],
            '31 décembre'                          => ['2026-12-31', LiturgicalSeason::Christmas,],
            '1er janvier'                          => ['2027-01-01', LiturgicalSeason::Christmas,],
            // Épiphanie le dimanche 3 janvier 2027, Baptême du Seigneur le dimanche suivant
            'Baptême du Seigneur 2027'             => ['2027-01-10', LiturgicalSeason::Christmas,],
            'lendemain du Baptême 2027'            => ['2027-01-11', LiturgicalSeason::Ordinary,],
            // Épiphanie le dimanche 7 janvier 2029 : Baptême le lundi 8
            'Baptême du Seigneur un lundi (2029)'  => ['2029-01-08', LiturgicalSeason::Christmas,],
            'lendemain du Baptême 2029'            => ['2029-01-09', LiturgicalSeason::Ordinary,],
            // Carême et temps pascal : Pâques le 5 avril 2026 et le 28 mars 2027
            'veille des Cendres 2026'              => ['2026-02-17', LiturgicalSeason::Ordinary,],
            'mercredi des Cendres 2026'            => ['2026-02-18', LiturgicalSeason::Lent,],
            'samedi saint 2026'                    => ['2026-04-04', LiturgicalSeason::Lent,],
            'Pâques 2026'                          => ['2026-04-05', LiturgicalSeason::Easter,],
            'Pentecôte 2026'                       => ['2026-05-24', LiturgicalSeason::Easter,],
            'lendemain de la Pentecôte 2026'       => ['2026-05-25', LiturgicalSeason::Ordinary,],
            'mercredi des Cendres 2027'            => ['2027-02-10', LiturgicalSeason::Lent,],
            'Pâques 2027'                          => ['2027-03-28', LiturgicalSeason::Easter,],
            'Pentecôte 2027'                       => ['2027-05-16', LiturgicalSeason::Easter,],
            // Pâques au plus tard (25 avril 2038) et très tôt (23 mars 2008)
            'veille de Pâques 2038'                => ['2038-04-24', LiturgicalSeason::Lent,],
            'Pâques 2038'                          => ['2038-04-25', LiturgicalSeason::Easter,],
            'veille de Pâques 2008'                => ['2008-03-22', LiturgicalSeason::Lent,],
            'Pâques 2008'                          => ['2008-03-23', LiturgicalSeason::Easter,],
        ];
    }

    // Seul le jour compte : un 29 novembre au soir, dans un autre fuseau, reste un 29 novembre
    public function test_the_time_and_the_time_zone_are_ignored(): void
    {
        $this->assertSame(
            LiturgicalSeason::Advent,
            LiturgicalCalendar::seasonOf(CarbonImmutable::parse('2026-11-29 23:59:59', 'Indian/Antananarivo')),
        );
        $this->assertSame(
            LiturgicalSeason::Ordinary,
            LiturgicalCalendar::seasonOf(CarbonImmutable::parse('2026-11-28 23:59:59', 'Pacific/Kiritimati')),
        );
    }
}
