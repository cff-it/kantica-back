<?php

namespace App\Support;

use App\Enums\SongListColumn;

// Préférences d'un compte (KAN-103), propres à chacun (décision du cadrage) : les informations de la liste du répertoire
// (`song_list_columns`, auteur et catégories par défaut), le thème (`theme` : `light`, `dark`, ou null tant que l'écran
// n'a pas enregistré celui du navigateur) et la taille du texte des paroles (`lyrics_size` : cran de -3 à 4, ou null
// de même). Depuis KAN-121, la vue de la saisie des présences d'un événement qui prend des inscriptions (`attendance_view` :
// `subscribers`, le tableau des inscrits, ou `choir`, toute la chorale par pupitre ; null tant qu'aucune n'a été choisie).
// Seules ces clés existent : une valeur rangée sous une autre clé est ignorée à la lecture
final class UserPreferences
{
    public const array KEYS = ['song_list_columns', 'theme', 'lyrics_size', 'attendance_view',];

    public const array ATTENDANCE_VIEWS = ['subscribers', 'choir',];

    public const int LYRICS_SIZE_MIN = -3;

    public const int LYRICS_SIZE_MAX = 4;

    /**
     * Préférences rangées, complétées par les valeurs par défaut
     *
     * @param  array<string, mixed>|null  $stored
     * @return array{song_list_columns: list<string>, theme: string|null, lyrics_size: int|null, attendance_view: string|null}
     */
    public static function withDefaults(?array $stored): array
    {
        $stored ??= [];
        $columns = $stored['song_list_columns'] ?? null;
        $theme = $stored['theme'] ?? null;
        $size = $stored['lyrics_size'] ?? null;
        $view = $stored['attendance_view'] ?? null;

        // Une valeur rangée invalide (écriture hors de l'application, colonne retirée depuis) revient à sa valeur par défaut
        // plutôt que de faire échouer la lecture (revue de la PR)
        return [
            'song_list_columns' => is_array($columns)
                ? array_values(array_unique(array_filter($columns, fn ($column) => is_string($column) && SongListColumn::tryFrom($column) !== null)))
                : SongListColumn::defaults(),
            'theme'       => in_array($theme, ['light', 'dark',], true) ? $theme : null,
            'lyrics_size'     => is_int($size) && $size >= self::LYRICS_SIZE_MIN && $size <= self::LYRICS_SIZE_MAX ? $size : null,
            'attendance_view' => in_array($view, self::ATTENDANCE_VIEWS, true) ? $view : null,
        ];
    }
}
