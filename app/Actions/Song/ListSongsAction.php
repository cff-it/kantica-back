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

        // Les filtres par catégorie (KAN-95) et par livret (KAN-96) et la recherche se cumulent ; `songsCount` compte
        // toujours tout le répertoire. Avec un livret choisi, la liste suit ses pages
        $matching = $all
            ->when($dto->categoryId !== null, fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $song->categories->contains('id', $dto->categoryId),
            ))
            ->when($dto->librettoId !== null, fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $song->libretti->contains('id', $dto->librettoId),
            ))
            ->when(filled($dto->search), fn (Collection $songs) => $songs->filter(
                fn (Song $song) => $this->matches($song, $dto->search, $dto->librettoId),
            ))
            ->sortBy(fn (Song $song) => $this->sortKey($song, $dto->librettoId))
            ->values();

        $page = new LengthAwarePaginator(
            $matching->forPage($dto->page, self::PER_PAGE)->values(),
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

    // Tous les termes saisis doivent se retrouver dans le titre ou l'auteur (« adeste wade » fonctionne) : ni la cote ni
    // les paroles (recherche étendue par KAN-101). L'auteur peut être absent. Un nombre seul trouve aussi la page (KAN-96)
    private function matches(Song $song, string $search, ?int $librettoId): bool
    {
        if ($this->isOnPage($song, $search, $librettoId)) {
            return true;
        }

        $haystack = $this->normalize(trim($song->title.' '.$song->author));
        $terms = preg_split('/\s+/', $this->normalize($search), -1, PREG_SPLIT_NO_EMPTY);

        return collect($terms)->every(fn (string $term) => str_contains($haystack, $term));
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
