<?php

namespace App\Enums;

/**
 * Origine d'une diapositive enregistrée (KAN-124) : générée d'après le programme de la messe, ou ajoutée à la main (jamais
 * touchée par la mise à jour). Une diapositive générée que la personne garde après le retrait de sa source devient ajoutée.
 */
enum MassSlideOrigin: string
{
    case Generated = 'generated';
    case Added = 'added';
}
