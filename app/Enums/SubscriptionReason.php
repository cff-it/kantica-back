<?php

namespace App\Enums;

/**
 * Motif facultatif d'une inscription à un événement (KAN-119, lot 8), avec son message : « Invitation » (le membre vient avec
 * des invités), « Absence possible » (« Éventualité d'absence » du besoin), « Autre ».
 */
enum SubscriptionReason: string
{
    case Invitation = 'invitation';
    case PossibleAbsence = 'possible_absence';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Invitation      => 'Invitation',
            self::PossibleAbsence => 'Absence possible',
            self::Other           => 'Autre',
        };
    }
}
