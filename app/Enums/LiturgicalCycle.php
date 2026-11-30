<?php

namespace App\Enums;

// Cycle des lectures du dimanche (KAN-21) : année A, B ou C, qui change au premier dimanche de l'Avent. Choisi à la création
// d'une messe (trois tuiles) ; le front le propose d'après la date
enum LiturgicalCycle: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
}
