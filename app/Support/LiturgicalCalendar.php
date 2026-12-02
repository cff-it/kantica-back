<?php

namespace App\Support;

use App\Enums\LiturgicalSeason;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

// Temps liturgique d'une date (KAN-21) : badge « Temps » des messes, calculé plutôt que saisi (décision du cadrage, 30 novembre
// 2026). Calendrier romain, avec l'Épiphanie fêtée le dimanche entre le 2 et le 8 janvier, comme en France et à Madagascar.
// Les fêtes (Toussaint, Christ Roi) ne sont pas distinguées : elles prennent le temps de leur date (Temps ordinaire)
final class LiturgicalCalendar
{
    // Début du « samedi soir » (KAN-106) : une messe du samedi à partir de cette heure est proposée comme messe dominicale
    // (messe anticipée du dimanche)
    public const string SATURDAY_EVENING = '16:00';

    // « Messe dominicale » proposée pour une date et une heure (« HH:MM » ou null) : un dimanche, ou un samedi soir. Ce n'est
    // qu'une proposition : la case reste modifiable (décision du cadrage du lot 6)
    public static function isSundayMassByDefault(CarbonInterface $date, ?string $time): bool
    {
        return $date->isSunday() || ($date->isSaturday() && $time !== null && $time >= self::SATURDAY_EVENING);
    }

    // Jour dont une messe prend les lectures (KAN-109) : le sien, ou le dimanche pour une messe dominicale du samedi (messe
    // anticipée du samedi soir, décision du cadrage du lot 6)
    public static function readingsDate(CarbonInterface $date, bool $isSundayMass): CarbonImmutable
    {
        $day = CarbonImmutable::create($date->year, $date->month, $date->day);

        return $isSundayMass && $day->isSaturday() ? $day->addDay() : $day;
    }

    public static function seasonOf(CarbonInterface $date): LiturgicalSeason
    {
        // Seul le jour compte : ni l'heure ni le fuseau de la date reçue
        $day = CarbonImmutable::create($date->year, $date->month, $date->day);

        // Noël : du 25 décembre au Baptême du Seigneur ; Avent : du premier dimanche de l'Avent au 24 décembre
        if ($day->gte(CarbonImmutable::create($day->year, 12, 25))) {
            return LiturgicalSeason::Christmas;
        }

        if ($day->gte(self::firstSundayOfAdvent($day->year))) {
            return LiturgicalSeason::Advent;
        }

        if ($day->lte(self::baptismOfTheLord($day->year))) {
            return LiturgicalSeason::Christmas;
        }

        // Carême : du mercredi des Cendres (46 jours avant Pâques) au samedi saint ; temps pascal : de Pâques à la Pentecôte
        $easter = self::easter($day->year);

        if ($day->gte($easter->subDays(46)) && $day->lt($easter)) {
            return LiturgicalSeason::Lent;
        }

        if ($day->gte($easter) && $day->lte($easter->addDays(49))) {
            return LiturgicalSeason::Easter;
        }

        return LiturgicalSeason::Ordinary;
    }

    // Quatrième dimanche avant Noël : le dimanche entre le 27 novembre et le 3 décembre
    private static function firstSundayOfAdvent(int $year): CarbonImmutable
    {
        $december3 = CarbonImmutable::create($year, 12, 3);

        return $december3->subDays($december3->dayOfWeek);
    }

    // Baptême du Seigneur : le dimanche qui suit l'Épiphanie (dimanche entre le 2 et le 8 janvier), ou le lundi quand
    // l'Épiphanie tombe le 7 ou le 8
    private static function baptismOfTheLord(int $year): CarbonImmutable
    {
        $january2 = CarbonImmutable::create($year, 1, 2);
        $epiphany = $january2->addDays((7 - $january2->dayOfWeek) % 7);

        return $epiphany->day >= 7 ? $epiphany->addDay() : $epiphany->addWeek();
    }

    // Dimanche de Pâques du calendrier grégorien (algorithme anonyme, dit de Meeus)
    private static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return CarbonImmutable::create($year, intdiv($n, 31), $n % 31 + 1);
    }
}
