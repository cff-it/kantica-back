<?php

namespace App\Support;

use App\Enums\SongListColumn;

// Préférences d'un compte (KAN-103), propres à chacun (décision du cadrage) : les informations de la liste du répertoire
// (`song_list_columns`, auteur et catégories par défaut), le thème (`theme` : `light`, `dark`, ou null tant que l'écran
// n'a pas enregistré celui du navigateur) et la taille du texte des paroles (`lyrics_size` : cran de -3 à 4, ou null
// de même). Seules ces clés existent : une valeur rangée sous une autre clé est ignorée à la lecture
final class UserPreferences
{
    public const array KEYS = ['song_list_columns', 'theme', 'lyrics_size',];

    public const int LYRICS_SIZE_MIN = -3;

    public const int LYRICS_SIZE_MAX = 4;

    /**
     * Préférences rangées, complétées par les valeurs par défaut
     *
     * @param  array<string, mixed>|null  $stored
     * @return array{song_list_columns: list<string>, theme: string|null, lyrics_size: int|null}
     */
    public static function withDefaults(?array $stored): array
    {
        $stored ??= [];

        return [
            'song_list_columns' => array_values($stored['song_list_columns'] ?? SongListColumn::defaults()),
            'theme'             => $stored['theme'] ?? null,
            'lyrics_size'       => $stored['lyrics_size'] ?? null,
        ];
    }
}
