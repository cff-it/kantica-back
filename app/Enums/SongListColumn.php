<?php

namespace App\Enums;

// Information facultative d'une ligne du répertoire (KAN-103) : chacun choisit les siennes dans « Préférences » ; titre,
// page et boutons rapides sont toujours là
enum SongListColumn: string
{
    case Author = 'author';
    case Categories = 'categories';
    case MassSetting = 'mass_setting';
    case Reference = 'reference';
    case LastSung = 'last_sung';

    /**
     * Sans choix enregistré : auteur et catégories (décision du cadrage)
     *
     * @return list<string>
     */
    public static function defaults(): array
    {
        return [self::Author->value, self::Categories->value,];
    }
}
