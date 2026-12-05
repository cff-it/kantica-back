<?php

namespace App\Enums;

/**
 * Statut d'un événement (KAN-117, lot 8) : calculé sur ses dates, sauf « Annulé », posé à la main et réversible. « En
 * cours » va du début à la fin de l'événement, ou, sans fin, jusqu'à la fin de son jour à l'heure de la chorale. Les mots
 * « fermé, actif, en prévision » du besoin désignent l'ouverture des inscriptions (KAN-119), pas ce statut.
 */
enum EventStatus: string
{
    case Upcoming = 'upcoming';
    case Ongoing = 'ongoing';
    case Finished = 'finished';
    case Cancelled = 'cancelled';
}
