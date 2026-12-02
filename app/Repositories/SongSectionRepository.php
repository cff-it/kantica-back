<?php

namespace App\Repositories;

use App\Enums\SectionType;
use App\Models\MassSongSection;
use App\Models\Song;
use App\Models\SongSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class SongSectionRepository
{
    /**
     * @return Collection<int, SongSection>
     */
    public function forSong(Song $song): Collection
    {
        return $song->sections()->get();
    }

    public function create(Song $song, array $data): SongSection
    {
        return $song->sections()->create($data);
    }

    // N'écrit que si une valeur change : une section renvoyée telle quelle ne coûte aucune requête
    public function update(SongSection $section, array $data): void
    {
        $section->fill($data);

        if ($section->isDirty()) {
            $section->save();
        }
    }

    /**
     * Parmi ces sections du cantique, celles qui figurent dans l'ordre d'une messe (`mass_song_sections`).
     * Les sections sont verrouillées d'abord : une messe qui voudrait en reprendre une attend la fin de la transaction
     * (clé étrangère), puis échoue si la section a été supprimée entre-temps, au lieu de la voir disparaître sans bruit.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function idsUsedInMasses(Song $song, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $locked = $song->sections()->whereIn('id', $ids)->lockForUpdate()->pluck('id');

        return MassSongSection::query()
            ->whereIn('song_section_id', $locked)
            ->distinct()
            ->pluck('song_section_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $ids
     */
    public function deleteByIds(Song $song, array $ids): void
    {
        // Rien à supprimer à chaque modification qui garde toutes les sections : pas de requête
        if ($ids === []) {
            return;
        }

        $song->sections()->whereIn('id', $ids)->delete();
    }

    /**
     * Libellés des strophes « autre » déjà saisis (KAN-97), proposés par le formulaire d'un chant : chacun une fois, du plus
     * utilisé au moins utilisé, puis par ordre alphabétique. 50 au plus.
     *
     * Deux saisies qui ne diffèrent que par la casse, les accents ou des espaces autour (« Pont » et « pont ») sont un même
     * libellé : leurs usages s'additionnent, et l'orthographe proposée est la plus utilisée (revue de la PR). Le regroupement
     * se fait en PHP, comme la recherche du répertoire (`Str::ascii`) : `LOWER()` de SQLite ignore les accents
     *
     * @return list<string>
     */
    public function otherLabels(): array
    {
        $spellings = SongSection::query()
            ->where('type', SectionType::Other->value)
            ->whereNotNull('label')
            ->select('label')
            ->selectRaw('COUNT(*) AS uses')
            ->groupBy('label')
            ->toBase()
            ->get()
            ->map(fn (object $row) => ['label' => trim($row->label), 'uses' => (int) $row->uses,])
            ->reject(fn (array $spelling) => $spelling['label'] === '')
            // L'orthographe la plus utilisée d'abord, puis l'ordre des octets : le même résultat sous SQLite et PostgreSQL
            ->sort(fn (array $a, array $b) => [$b['uses'], $a['label'],] <=> [$a['uses'], $b['label'],]);

        $labels = [];

        foreach ($spellings as $spelling) {
            $key = Str::ascii(Str::lower($spelling['label']));
            $labels[$key] ??= ['label' => $spelling['label'], 'key' => $key, 'uses' => 0,];
            $labels[$key]['uses'] += $spelling['uses'];
        }

        return collect($labels)
            ->sort(fn (array $a, array $b) => [$b['uses'], $a['key'],] <=> [$a['uses'], $b['key'],])
            ->take(50)
            ->pluck('label')
            ->values()
            ->all();
    }
}
