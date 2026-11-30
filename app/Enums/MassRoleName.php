<?php

namespace App\Enums;

// Rôles tenus à une messe (table `mass_roles` du MCD : « Animation, 1ère lecture, etc. »). Seule l'animation est saisie
// pour l'instant (KAN-26, décision du cadrage du 1er décembre 2026) : la ligne est créée par sa migration
enum MassRoleName: string
{
    case Animation = 'Animation';
}
