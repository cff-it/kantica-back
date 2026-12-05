<?php

namespace App\Enums;

/**
 * Codes des types d'événements de départ (KAN-117, lot 8 ; avant, les quatre valeurs fixes de `events.type`, KAN-12). Les
 * types sont une liste (`event_types`) que le droit « gérer les événements » complète ; seuls ceux de départ ont un code.
 * Le classement de présence ne compte que la répétition (KAN-122), qui ne peut donc pas être masquée.
 */
enum EventTypeCode: string
{
    case Repetition = 'repetition';
    case Mass = 'messe';
    case Concert = 'concert';
    case Recollection = 'recollection';
    // « Événement particulier » (« Autre » avant le lot 8)
    case Other = 'autre';
}
