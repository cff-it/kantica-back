<?php

namespace App\Enums;

use Carbon\CarbonInterface;

// Statut du programme d'une messe (KAN-110, lot 6) : Brouillon, Prêt, Terminé. Seuls « draft » et « ready » sont rangés :
// un programme prêt devient « Terminé » le lendemain de la messe, à l'heure de la chorale, calculé à la lecture (décision du
// cadrage : pas de tâche planifiée). Un brouillon reste un brouillon, même une fois la date passée
enum MassStatus: string
{
    case Draft = 'draft';
    case Ready = 'ready';
    case Done = 'done';

    /**
     * Statuts qu'on choisit : « Terminé » ne se choisit pas, il se constate
     *
     * @return list<string>
     */
    public static function settable(): array
    {
        return [self::Draft->value, self::Ready->value,];
    }

    // Statut affiché d'une messe de la date `$date`, rangée avec `$stored` ; `$today` : date du jour à l'heure de la chorale
    // (ChoirTime::today)
    public static function effective(self $stored, CarbonInterface $date, string $today): self
    {
        return $stored === self::Ready && $date->toDateString() < $today ? self::Done : $stored;
    }
}
