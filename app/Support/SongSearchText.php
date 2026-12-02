<?php

namespace App\Support;

use App\Models\Song;
use Illuminate\Support\Str;

// Texte de recherche d'un chant (KAN-101), rangé dans les colonnes `search_*` de `songs` : chaque partie normalisée
// (minuscules, sans accents : « Cœur » → « coeur », « Æterna » → « aeterna », « Straße » → « strasse »), comme les mots
// cherchés, pour qu'un simple LIKE donne le même résultat sous PostgreSQL et SQLite (sans l'extension `unaccent`). Les valeurs
// d'une même colonne sont séparées par un retour à la ligne : un mot cherché ne se lit pas à cheval sur deux valeurs
final class SongSearchText
{
    public static function normalize(?string $value): string
    {
        return Str::lower(Str::ascii(Str::lower((string) $value)));
    }

    /**
     * @return list<string> mots d'une recherche, normalisés
     */
    public static function terms(string $search): array
    {
        return preg_split('/\s+/', self::normalize($search), -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Colonnes tirées du chant lui-même : titre (aussi la clé de tri du répertoire), noms usuels, auteur et cote
     *
     * @return array{search_title: string, search_aliases: string, search_details: string}
     */
    public static function own(Song $song): array
    {
        return [
            'search_title'   => self::normalize($song->title),
            'search_aliases' => self::lines($song->aliases ?? []),
            'search_details' => self::lines([$song->author, $song->reference,]),
        ];
    }

    /**
     * Colonnes tirées de ses relations, chargées : noms de ses catégories et de ses livrets, sa messe chantée et son
     * compositeur ; texte de ses strophes
     *
     * @return array{search_related: string, search_lyrics: string}
     */
    public static function related(Song $song): array
    {
        return [
            'search_related' => self::lines([
                ...$song->categories->pluck('name'),
                ...$song->libretti->pluck('name'),
                $song->massSetting?->name,
                $song->massSetting?->composer,
            ]),
            'search_lyrics' => self::lines($song->sections->pluck('lyrics')),
        ];
    }

    /**
     * @param  iterable<string|null>  $values
     */
    private static function lines(iterable $values): string
    {
        return self::normalize(collect($values)->filter(fn (?string $value) => filled($value))->implode("\n"));
    }
}
