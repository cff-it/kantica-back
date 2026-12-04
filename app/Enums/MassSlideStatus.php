<?php

namespace App\Enums;

/**
 * Ce qu'une diapositive retouchée attend de la personne (KAN-124), calculé à chaque lecture : sa source a changé (« À mettre à
 * jour » : « Mettre à jour » ou « Garder mes retouches »), ou elle a disparu de la messe (« Retirée de la messe » : « Supprimer »
 * ou « Garder »). Une diapositive non retouchée n'attend jamais rien : elle suit la messe seule.
 */
enum MassSlideStatus: string
{
    case Outdated = 'outdated';
    case Removed = 'removed';
}
