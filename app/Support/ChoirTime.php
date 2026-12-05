<?php

namespace App\Support;

use Carbon\Carbon;

// Heure de la chorale (KAN-12) : les dates sont stockées dans le fuseau de l'application (UTC), mais « le jour de
// l'événement » se lit dans le fuseau de la chorale (`kantica.timezone`, Indian/Antananarivo)
final class ChoirTime
{
    // Fin de la journée en cours dans le fuseau de la chorale, exprimée dans le fuseau de l'application : directement
    // comparable aux dates des événements en base
    public static function endOfToday(): Carbon
    {
        return Carbon::now(config('kantica.timezone'))
            ->endOfDay()
            ->setTimezone(config('app.timezone'));
    }

    // Début de la journée en cours dans le fuseau de la chorale, exprimé dans le fuseau de l'application : un événement sans
    // date de fin reste « En cours » jusqu'à la fin de son jour (KAN-117)
    public static function startOfToday(): Carbon
    {
        return Carbon::now(config('kantica.timezone'))
            ->startOfDay()
            ->setTimezone(config('app.timezone'));
    }

    // Minuit d'un jour (« 2023-01-01 ») à l'heure de la chorale, exprimé dans le fuseau de l'application : début de la
    // période des classements (KAN-3), directement comparable aux dates des événements en base
    public static function startOfDay(string $date): Carbon
    {
        return Carbon::parse($date, config('kantica.timezone'))
            ->startOfDay()
            ->setTimezone(config('app.timezone'));
    }

    // Date du jour dans le fuseau de la chorale (« 2026-11-30 ») : une messe du jour reste « à venir » jusqu'à minuit, heure
    // d'Antananarivo (KAN-21)
    public static function today(): string
    {
        return Carbon::now(config('kantica.timezone'))->toDateString();
    }

    // Date saisie dans un formulaire : sans décalage (« 2026-12-05 17:00 »), elle se lit dans le fuseau de la chorale ;
    // avec un décalage (« …T17:00:00+03:00 », « …Z »), il est respecté. Le résultat est dans le fuseau de l'application
    public static function parse(string $value): Carbon
    {
        return Carbon::parse($value, config('kantica.timezone'))->setTimezone(config('app.timezone'));
    }
}
