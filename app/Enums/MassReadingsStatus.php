<?php

namespace App\Enums;

// Issue de la récupération des lectures du jour d'une messe (KAN-109) : copiées ; l'AELF n'a pas répondu ; elle ne donne
// aucune lecture ce jour-là ; la messe n'a aucun élément qui en reçoive ; la date de la messe (ou sa case « Messe
// dominicale ») a changé pendant l'appel à l'AELF, rien n'est écrit (revue de la PR)
enum MassReadingsStatus: string
{
    case Fetched = 'fetched';
    case Unavailable = 'unavailable';
    case Missing = 'missing';
    case NotNeeded = 'not_needed';
    case Outdated = 'outdated';
}
