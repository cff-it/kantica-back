<?php

namespace App\Enums;

/**
 * État des inscriptions d'un événement (KAN-119, lot 8), calculé sur ses dates (`Event::subscriptionsStatus`) : `none`,
 * l'événement n'en accepte pas ; `planned`, elles ouvriront plus tard (« en prévision ») ; `open`, ouvertes ; `closed`,
 * closes (clôture passée, événement commencé ou annulé).
 */
enum SubscriptionsStatus: string
{
    case None = 'none';
    case Planned = 'planned';
    case Open = 'open';
    case Closed = 'closed';
}
