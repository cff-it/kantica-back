<?php

namespace App\Enums;

use Illuminate\Support\Str;

// Les quatre pupitres de la chorale (KAN-116 : « pupitre » et non plus « voix » ou « groupe de voix »)
enum VoicePart: string
{
    case Soprano = 'S';
    case Alto = 'A';
    case Tenor = 'T';
    case Bass = 'B';

    // Reconnaît « S », « soprano », « Ténor », « Basse »... sans tenir compte de la casse, des accents ni des espaces autour
    public static function fromLabel(string $label): ?self
    {
        return match (Str::lower(Str::ascii(trim($label)))) {
            's', 'soprano' => self::Soprano,
            'a', 'alto' => self::Alto,
            't', 'tenor' => self::Tenor,
            'b', 'basse', 'bass' => self::Bass,
            default => null,
        };
    }

    // Nom affiché du pupitre, comme à l'écran (« pupitre Ténor » dans le rappel de l'export)
    public function label(): string
    {
        return match ($this) {
            self::Soprano => 'Soprano',
            self::Alto => 'Alto',
            self::Tenor => 'Ténor',
            self::Bass => 'Basse',
        };
    }

    /**
     * Types de voix de départ du pupitre (KAN-116, décision du cadrage du lot 7), dans l'ordre de la liste. Un pupitre les
     * reçoit à sa création (SyncVoicesAction) ; l'admin complète et corrige ensuite la liste.
     *
     * @return list<string>
     */
    public function startingTypes(): array
    {
        return match ($this) {
            self::Soprano, self::Tenor => ['Léger', 'Lyrique', 'Dramatique',],
            self::Alto => ['Mezzo-soprano', 'Alto', 'Contralto',],
            self::Bass => ['Baryton', 'Basse chantante', 'Basse profonde',],
        };
    }
}
