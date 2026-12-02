<?php

namespace App\Enums;

// Famille d'une catégorie de chants (KAN-95, décision de l'utilisateur du 1er décembre 2026) : les temps liturgiques
// (liste fixe, créée par la migration), l'ordinaire de la liturgie (Entrée, Kyrie, Gloria…) et les thèmes (Marial,
// Pentecôte…). Les deux dernières sont administrables ; un temps liturgique ne se crée, ne se modifie ni ne se supprime
enum SongCategoryFamily: string
{
    case Season = 'season';
    case Ordinary = 'ordinary';
    case Theme = 'theme';

    /**
     * Familles où l'admin ajoute, modifie et supprime des catégories.
     *
     * @return list<self>
     */
    public static function editable(): array
    {
        return [self::Ordinary, self::Theme,];
    }
}
