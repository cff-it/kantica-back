<?php

namespace App\Actions\Song;

use App\DTOs\Song\ListSongsDTO;
use App\DTOs\Song\SongListResultDTO;
use App\Models\Libretto;
use App\Models\Song;
use App\Repositories\SongRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

readonly class ListSongsAction
{
    private const int PER_PAGE = 20;

    public function __construct(private SongRepository $songs) {}

    /*
     * Comme la liste des membres (ListMembersAction) : recherche, tri et pagination en PHP sur tout le répertoire, pour
     * une recherche insensible aux accents identique sur PostgreSQL et SQLite. Seules les quatre colonnes de la liste sont
     * lues, avec les thèmes de chaque cantique (`allForList`). Hypothèse de volume : le répertoire d'une chorale, quelques
     * centaines de cantiques (références jusqu'à 101 sur la maquette). Au-delà de quelques milliers, filtrer et paginer
     * en SQL (extension `unaccent`).
     */
    public function __invoke(ListSongsDTO $dto): SongListResultDTO
    {
        $all = $this->songs->allForList();

        // Les filtres par catégorie (KAN-95), par livret (KAN-96) et par messe chantée (KAN-99) et la recherche se cumulent ; `songsCount` compte
        // toujours tout le répertoire. Avec un livret choisi, la liste suit ses pages
        $matching = $all
            ->when($dto->categoryId !== null, fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $song->categories->contains('id', $dto->categoryId),
            ))
            ->when($dto->librettoId !== null, fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $song->libretti->contains('id', $dto->librettoId),
            ))
            ->when($dto->massSettingId !== null, fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $song->mass_setting_id === $dto->massSettingId,
            ))
            ->when(filled($dto->search), fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $this->matches($song, $dto->search, $dto->librettoId),
            ))
            ->sortBy(fn (Song $song) => $this->sortKey($song, $dto->librettoId))
            ->values();

        // Nom usuel qui a fait trouver chaque chant de la page (KAN-98), posé sur le modèle pour SongListItemResource
        $rows = $matching->forPage($dto->page, self::PER_PAGE)->values()->each(
            fn (Song $song) => $song->setAttribute(
                'matched_alias',
                filled($dto->search) ? $this->matchedAlias($song, $dto->search) : null,
            ),
        );

        $page = new LengthAwarePaginator(
            $rows,
            $matching->count(),
            self::PER_PAGE,
            $dto->page,
            ['path' => Paginator::resolveCurrentPath(),],
        );

        return new SongListResultDTO(
            songs: $page->withQueryString(),
            songsCount: $all->count(),
        );
    }

    // Tous les termes saisis doivent se retrouver dans le titre, l'auteur ou les noms usuels (KAN-98) : « adeste wade » ou
    // « minuit chretiens » fonctionnent. Ni la cote ni les paroles (recherche étendue par KAN-101). L'auteur peut être absent.
    // Un nombre seul trouve aussi la page (KAN-96)
    private function matches(Song $song, string $search, ?int $librettoId): bool
    {
        if ($this->isOnPage($song, $search, $librettoId)) {
            return true;
        }

        return $this->containsAll($song->title.' '.$song->author.' '.implode(' ', $song->aliases ?? []), $search);
    }

    // Nom usuel qui a fait trouver le chant (KAN-98, décision du cadrage : la liste l'affiche sous le titre). Seuls comptent
    // les termes que le titre et l'auteur ne contiennent pas (revue de la PR) : rien s'il n'y en a pas ; sinon le premier
    // nom usuel qui les contient tous, à défaut le premier qui en contient un
    private function matchedAlias(Song $song, string $search): ?string
    {
        $main = $this->normalize(trim($song->title.' '.$song->author));
        $missing = array_values(array_filter($this->terms($search), fn (string $term) => !str_contains($main, $term)));

        if ($missing === []) {
            return null;
        }

        $aliases = collect($song->aliases ?? []);
        $found = fn (string $alias, string $term) => str_contains($this->normalize($alias), $term);

        return $aliases->first(fn (string $alias) => collect($missing)->every(fn (string $term) => $found($alias, $term)))
            ?? $aliases->first(fn (string $alias) => collect($missing)->contains(fn (string $term) => $found($alias, $term)));
    }

    private function containsAll(string $text, string $search): bool
    {
        $haystack = $this->normalize(trim($text));

        return collect($this->terms($search))->every(fn (string $term) => str_contains($haystack, $term));
    }

    /**
     * @return list<string> termes de la recherche, sans casse ni accents
     */
    private function terms(string $search): array
    {
        return preg_split('/\s+/', $this->normalize($search), -1, PREG_SPLIT_NO_EMPTY);
    }

    // Un nombre seul (« 41 ») trouve les chants de cette page, exactement (41 et non 141, décision du cadrage) : dans le
    // livret choisi, sinon dans n'importe quel livret
    private function isOnPage(Song $song, string $search, ?int $librettoId): bool
    {
        $term = trim($search);

        if (preg_match('/^\d{1,4}$/', $term) !== 1) {
            return false;
        }

        return $song->libretti->contains(
            fn (Libretto $libretto) => ($librettoId === null || $libretto->id === $librettoId)
                && (int) $libretto->pivot->page === (int) $term,
        );
    }

    // Tri par titre, sans tenir compte de la casse ni des accents : « Ô filii » est rangé avec les O. Avec un livret
    // choisi (KAN-96), par page d'abord ; les chants d'une même page, par titre
    private function sortKey(Song $song, ?int $librettoId): array
    {
        $byTitle = [$this->normalize($song->title), $song->id,];

        if ($librettoId === null) {
            return $byTitle;
        }

        return [(int) $song->libretti->firstWhere('id', $librettoId)?->pivot->page, ...$byTitle,];
    }

    // Minuscules puis translittération : « Cœur » → « coeur », « Æterna » → « aeterna », « Straße » → « strasse »
    private function normalize(string $value): string
    {
        return Str::ascii(Str::lower($value));
    }
}
