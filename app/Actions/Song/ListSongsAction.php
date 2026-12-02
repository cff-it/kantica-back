<?php

namespace App\Actions\Song;

use App\DTOs\Song\ListSongsDTO;
use App\DTOs\Song\SongListResultDTO;
use App\Models\Libretto;
use App\Models\Song;
use App\Repositories\SongRepository;
use App\Support\SongSearchText;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

readonly class ListSongsAction
{
    private const int PER_PAGE = 20;

    // Mots d'une recherche pris en compte : les 10 premiers, sans doublon (revue de la PR : jusqu'à 50 mots tenaient dans les
    // 100 caractères, chacun cherché dans cinq colonnes)
    private const int MAX_TERMS = 10;

    // Mots d'un extrait des paroles : jusqu'à 5 avant le mot trouvé, 12 en tout
    private const int EXCERPT_BEFORE = 5;

    private const int EXCERPT_WORDS = 12;

    // Ordre de `found_in`, celui de la recherche : titre, noms usuels et page ; autres informations ; paroles
    private const array FIELDS = ['title', 'alias', 'page', 'author', 'reference', 'category', 'libretto', 'mass_setting', 'lyrics',];

    public function __construct(private SongRepository $songs) {}

    /*
     * Répertoire (US-04) : filtres, recherche, tri et pagination en SQL (KAN-101, SongRepository::pageForList), sur le texte
     * normalisé de chaque chant ; le résultat est le même sous PostgreSQL et SQLite. Les filtres par catégorie (KAN-95), par
     * livret (KAN-96) et par messe chantée (KAN-99) et la recherche se cumulent ; `songsCount` compte tout le répertoire.
     * Pour chaque ligne trouvée par une recherche, PHP précise où ses mots ont été trouvés et, s'il a fallu les paroles,
     * l'extrait qui les contient (20 lignes au plus)
     */
    public function __invoke(ListSongsDTO $dto): SongListResultDTO
    {
        $terms = filled($dto->search)
            ? array_slice(array_values(array_unique(SongSearchText::terms($dto->search))), 0, self::MAX_TERMS)
            : [];

        // Une recherche dont il ne reste aucun mot une fois normalisée (émojis, signes que la translittération retire) ne
        // trouve rien, plutôt que tout le répertoire (revue de la PR)
        if (filled($dto->search) && $terms === []) {
            return new SongListResultDTO(
                songs: (new LengthAwarePaginator([], 0, self::PER_PAGE, $dto->page, ['path' => Paginator::resolveCurrentPath(),]))
                    ->withQueryString(),
                songsCount: $this->songs->count(),
            );
        }

        $page = $this->songs->pageForList($terms, $dto->categoryId, $dto->librettoId, $dto->massSettingId, $dto->page, self::PER_PAGE);

        if ($terms !== []) {
            $rows = $page->getCollection();
            $this->songs->loadLyrics($rows->filter(fn (Song $song) => (int) $song->getAttribute('search_rank') === 3));
            $rows->each(fn (Song $song) => $song->setAttribute('matched_alias', $this->matchedAlias($song, $terms))
                ->setAttribute('search_match', $this->match($song, $terms, $dto->librettoId)));
        }

        return new SongListResultDTO(
            songs: $page->withQueryString(),
            songsCount: $this->songs->count(),
        );
    }

    /**
     * Où la recherche a trouvé le chant (KAN-101), dans l'ordre de la recherche : pour chaque mot, le titre, les noms usuels
     * ou la page s'ils le contiennent ; sinon l'auteur, la cote, les catégories, les livrets ou la messe chantée ; sinon les
     * paroles, avec l'extrait de la strophe qui contient le premier de ces mots
     *
     * @param  list<string>  $terms
     * @return array{found_in: list<string>, excerpt: string|null}
     */
    private function match(Song $song, array $terms, ?int $librettoId): array
    {
        $values = [
            'title'        => [$song->title,],
            'alias'        => $song->aliases ?? [],
            'author'       => [$song->author,],
            'reference'    => [$song->reference,],
            'category'     => $song->categories->pluck('name')->all(),
            'libretto'     => $song->libretti->pluck('name')->all(),
            'mass_setting' => [$song->massSetting?->name, $song->massSetting?->composer,],
        ];
        $found = [];
        $lyricsTerm = null;

        foreach ($terms as $term) {
            $contains = fn (string $field) => $field === 'page'
                ? $this->isOnPage($song, $term, $librettoId)
                : collect($values[$field])->contains(fn (?string $value) => str_contains(SongSearchText::normalize($value), $term));
            $hits = array_filter(['title', 'alias', 'page',], $contains)
                ?: array_filter(['author', 'reference', 'category', 'libretto', 'mass_setting',], $contains);

            if ($hits === []) {
                $hits = ['lyrics',];
                $lyricsTerm ??= $term;
            }

            $found = [...$found, ...$hits,];
        }

        return [
            'found_in' => array_values(array_intersect(self::FIELDS, $found)),
            'excerpt'  => $lyricsTerm === null ? null : $this->excerpt($song, $lyricsTerm),
        ];
    }

    // Extrait des paroles (KAN-101) : la ligne de la première strophe qui contient le mot, réduite à 12 mots autour de lui,
    // « … » marquant les coupures. Les mots sont gardés tels que saisis (accents compris)
    private function excerpt(Song $song, string $term): ?string
    {
        $song->loadMissing('sections');

        foreach ($song->sections as $section) {
            foreach (preg_split('/\R/u', (string) $section->lyrics) as $line) {
                $words = preg_split('/\s+/u', trim($line), -1, PREG_SPLIT_NO_EMPTY);

                foreach ($words as $index => $word) {
                    if (str_contains(SongSearchText::normalize($word), $term)) {
                        $start = max(0, $index - self::EXCERPT_BEFORE);

                        return ($start > 0 ? '… ' : '')
                            .implode(' ', array_slice($words, $start, self::EXCERPT_WORDS))
                            .($start + self::EXCERPT_WORDS < count($words) ? ' …' : '');
                    }
                }
            }
        }

        return null;
    }

    // Nom usuel qui a fait trouver le chant (KAN-98, décision du cadrage : la liste l'affiche sous le titre). Seuls comptent
    // les mots que le titre et l'auteur ne contiennent pas (revue de la PR) : rien s'il n'y en a pas ; sinon le premier
    // nom usuel qui les contient tous, à défaut le premier qui en contient un
    /**
     * @param  list<string>  $terms
     */
    private function matchedAlias(Song $song, array $terms): ?string
    {
        $main = SongSearchText::normalize(trim($song->title.' '.$song->author));
        $missing = array_values(array_filter($terms, fn (string $term) => !str_contains($main, $term)));

        if ($missing === []) {
            return null;
        }

        $aliases = collect($song->aliases ?? []);
        $found = fn (string $alias, string $term) => str_contains(SongSearchText::normalize($alias), $term);

        return $aliases->first(fn (string $alias) => collect($missing)->every(fn (string $term) => $found($alias, $term)))
            ?? $aliases->first(fn (string $alias) => collect($missing)->contains(fn (string $term) => $found($alias, $term)));
    }

    // Un nombre de 1 à 4 chiffres est la page exacte du chant (« 41 » et non 141, décision du cadrage de KAN-96) : dans le
    // livret choisi, sinon dans n'importe quel livret ; la même règle que la requête (SongRepository::pageForList)
    private function isOnPage(Song $song, string $term, ?int $librettoId): bool
    {
        if (preg_match('/^\d{1,4}$/', $term) !== 1) {
            return false;
        }

        return $song->libretti->contains(
            fn (Libretto $libretto) => ($librettoId === null || $libretto->id === $librettoId)
                && (int) $libretto->pivot->page === (int) $term,
        );
    }
}
