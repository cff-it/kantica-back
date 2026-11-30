<?php

namespace App\Enums;

// Onglets de la liste des messes (KAN-21) : « À venir », à partir du jour même (heure de la chorale), et « Passées »
enum MassPeriod: string
{
    case Upcoming = 'upcoming';
    case Past = 'past';
}
