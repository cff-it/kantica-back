<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// Ordre des catégories de chants (KAN-95), partout où elles sont listées (écran « Catégories », pastilles d'un chant) :
// les temps liturgiques dans l'ordre de l'année, puis l'ordinaire de la liturgie et les thèmes dans l'ordre de leur
// création (la liste de départ de l'ordinaire suit l'ordre de la messe). Expressions SQL acceptées par PostgreSQL et SQLite
final class SongCategoryOrder
{
    private const string FAMILY = "case song_categories.family when 'season' then 0 when 'ordinary' then 1 else 2 end";

    private const string SEASON = "case song_categories.code when 'advent' then 0 when 'christmas' then 1 "
        ."when 'lent' then 2 when 'easter' then 3 when 'ordinary' then 4 else 5 end";

    /**
     * @template TQuery of Builder|BelongsToMany
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function apply(Builder|BelongsToMany $query): Builder|BelongsToMany
    {
        return $query
            ->orderByRaw(self::FAMILY)
            ->orderByRaw(self::SEASON)
            ->orderBy('song_categories.id');
    }
}
