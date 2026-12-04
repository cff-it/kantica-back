<?php

namespace App\Enums;

/**
 * Type d'un externe de la chorale (KAN-115) : Famille (d'un membre), Invité, Musicien (décision du cadrage du lot 7). L'ordre
 * des cas est celui des compteurs de la liste (`meta.type_counts`).
 */
enum ExternalType: string
{
    case Family = 'family';
    case Guest = 'guest';
    case Musician = 'musician';
}
