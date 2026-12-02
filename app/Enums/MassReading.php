<?php

namespace App\Enums;

// Lecture du jour que reçoit un élément de la messe (KAN-109), récupérée de l'AELF : la 1re lecture, le psaume (son refrain
// et ses strophes), la 2e lecture, l'acclamation (le verset avant l'Évangile) et l'Évangile. Posée sur les éléments de la
// structure des messes, et recopiée par chaque nouvelle messe
enum MassReading: string
{
    case FirstReading = 'lecture_1';
    case Psalm = 'psaume';
    case SecondReading = 'lecture_2';
    case Acclamation = 'acclamation';
    case Gospel = 'evangile';

    public function label(): string
    {
        return match ($this) {
            self::FirstReading  => '1re lecture',
            self::Psalm         => 'Psaume',
            self::SecondReading => '2e lecture',
            self::Acclamation   => 'Acclamation',
            self::Gospel        => 'Évangile',
        };
    }
}
