<?php

namespace App\Repositories;

use App\DTOs\Song\ListSongsDTO;
use App\Enums\SongCategoryFamily;
use App\Enums\SongLinkKind;
use App\Models\Libretto;
use App\Models\LinkType;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLibretto;
use App\Support\ChoirTime;
use App\Support\SongSearchText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SongRepository
{
    // Index unique de `songs.reference` (migration 2026_11_29_000000, KAN-13)
    public const string REFERENCE_UNIQUE_INDEX = 'songs_reference_unique';

    public function all(): Collection
    {
        return Song::orderBy('title')->get();
    }

    // Une ligne du répertoire : les colonnes affichées, ses catégories (KAN-95), ses pages dans les livrets (KAN-96), sa
    // messe chantée (KAN-99), son premier lien et ses partitions visibles (KAN-100), chaque relation en une requête
    private const array LIST_COLUMNS = ['songs.id', 'songs.title', 'songs.author', 'songs.reference', 'songs.aliases', 'songs.mass_setting_id',];

    /**
     * Page du répertoire (KAN-101) : filtres, recherche, tri et pagination en SQL, sur le texte normalisé de chaque chant
     * (colonnes `search_*`, voir SongSearchText). Chaque mot doit se trouver dans le titre, un nom usuel, l'auteur, la cote,
     * une catégorie, un livret, la messe chantée ou les paroles ; un nombre de 1 à 4 chiffres trouve aussi la page exacte
     * (« 41 » et non 141, dans le livret choisi, sinon dans tous, KAN-96). Rang de chaque ligne (`search_rank`) : 1 quand le
     * titre, les noms usuels ou la page suffisent à tous les mots, 2 avec les autres informations, 3 quand il faut les
     * paroles. Tri : rang, page dans le livret choisi, titre (sans casse ni accents), identifiant. Filtres (KAN-102) :
     * catégories (« ou » dans une famille, « et » entre familles), livret, messe chantée, avec une partition visible, avec un
     * lien YouTube
     *
     * @param  list<string>  $terms  mots de la recherche, normalisés (SongSearchText::terms) ; vide sans recherche
     */
    public function pageForList(array $terms, ListSongsDTO $filters, int $perPage): LengthAwarePaginator
    {
        $librettoId = $filters->librettoId;
        $query = Song::query()
            ->select(self::LIST_COLUMNS)
            // Dernière fois chanté (KAN-103, information de la liste au choix) : la messe la plus récente jusqu'au jour de la
            // chorale compris (une messe préparée pour plus tard n'est pas encore « chantée »), en sous-requête : une seule
            // requête pour toute la page. Comparée au lendemain : sous SQLite, la date est rangée avec une heure
            ->selectSub(
                DB::table('mass_songs')
                    ->join('mass_parts', 'mass_parts.id', '=', 'mass_songs.mass_part_id')
                    ->join('masses', 'masses.id', '=', 'mass_parts.mass_id')
                    ->whereColumn('mass_songs.song_id', 'songs.id')
                    ->where('masses.date', '<', Carbon::parse(ChoirTime::today())->addDay()->toDateString())
                    ->selectRaw('max(masses.date)'),
                'last_sung_at',
            )
            ->with(self::listRelations())
            ->when($filters->massSettingId !== null, fn (Builder $songs) => $songs->where('songs.mass_setting_id', $filters->massSettingId))
            ->when($filters->withScore, fn (Builder $songs) => $songs->whereExists(
                fn ($scores) => $scores->selectRaw('1')->from('song_scores')
                    ->whereColumn('song_scores.song_id', 'songs.id')
                    ->where('song_scores.is_masked', false),
            ))
            ->when($filters->withVideo, fn (Builder $songs) => $songs->whereExists(
                fn ($links) => $links->selectRaw('1')->from('song_links')
                    ->join('link_types', 'link_types.id', '=', 'song_links.link_id')
                    ->whereColumn('song_links.song_id', 'songs.id')
                    ->where('link_types.name', SongLinkKind::YouTube->typeName()),
            ))
            // Livret choisi (KAN-96) : ses chants seulement, triés par page
            ->when($librettoId !== null, fn (Builder $songs) => $songs->join(
                'song_libretti as chosen',
                fn ($join) => $join->on('chosen.song_id', '=', 'songs.id')->where('chosen.libretto_id', '=', $librettoId),
            ));

        if ($terms !== []) {
            $main = [];
            $wide = [];

            foreach ($terms as $term) {
                [$mainSql, $mainBindings] = $this->mainMatch($term, $librettoId);
                $like = $this->likePattern($term);
                $details = "songs.search_details like ? escape '!' or songs.search_related like ? escape '!'";
                $query->whereRaw("({$mainSql} or {$details} or songs.search_lyrics like ? escape '!')", [...$mainBindings, $like, $like, $like,]);
                $main[] = [$mainSql, $mainBindings,];
                $wide[] = ["({$mainSql} or {$details})", [...$mainBindings, $like, $like,],];
            }

            $all = fn (array $parts) => [implode(' and ', array_column($parts, 0)), array_merge(...array_column($parts, 1)),];
            [$mainAll, $mainAllBindings] = $all($main);
            [$wideAll, $wideAllBindings] = $all($wide);
            $query->selectRaw(
                "(case when ({$mainAll}) then 1 when ({$wideAll}) then 2 else 3 end) as search_rank",
                [...$mainAllBindings, ...$wideAllBindings,],
            )->orderBy('search_rank');
        }

        // Suggestions (KAN-108, décisions du cadrage du lot 6) : les chants qui ont la catégorie de l'élément et le temps de la
        // messe, puis ceux qui ont l'un des deux, puis le reste ; avec une recherche, son ordre passe d'abord (rang de la
        // recherche, puis suggestions). Seuls l'ordinaire et le temps liturgique comptent, pas les thèmes. Rien n'est retiré
        if ($filters->suggests()) {
            $this->orderBySuggestion($query, $filters);
        }

        // Catégories (KAN-102) : une condition par famille, chacune satisfaite par l'une de ses catégories ; aucune requête
        // sans catégorie choisie. Une catégorie supprimée entre la validation et cette lecture ne trouve aucun chant : la
        // liste est vide, plutôt que tout le répertoire si elle était seule de sa famille (revue de la PR)
        if ($filters->categoryIds !== []) {
            $categories = SongCategory::query()->whereKey($filters->categoryIds)->get(['id', 'family',]);

            if ($categories->count() !== count($filters->categoryIds)) {
                $query->whereRaw('1 = 0');
            }

            $categories
                ->groupBy(fn (SongCategory $category) => $category->family->value)
                ->each(fn ($family) => $query->whereExists(
                    fn ($pivot) => $pivot->selectRaw('1')->from('song_song_category')
                        ->whereColumn('song_song_category.song_id', 'songs.id')
                        ->whereIn('song_song_category.song_category_id', $family->pluck('id')->all()),
                ));
        }

        return $query
            ->when($librettoId !== null, fn (Builder $songs) => $songs->orderBy('chosen.page'))
            ->orderByRaw($this->titleOrder())
            ->orderBy('songs.id')
            ->paginate($perPage, ['*',], 'page', $filters->page);
    }

    public function count(): int
    {
        return Song::count();
    }

    // Rang de suggestion d'un chant (KAN-108) : 2 avec la catégorie de l'élément et le temps de la messe, 1 avec l'un des deux,
    // 0 sinon ; `suggestion_rank` de chaque ligne. Le temps est la catégorie de cette famille qui porte son code (KAN-95)
    private function orderBySuggestion(Builder $query, ListSongsDTO $filters): void
    {
        $seasonId = $filters->suggestSeason === null
            ? null
            : SongCategory::query()
                ->where('family', SongCategoryFamily::Season)
                ->where('code', $filters->suggestSeason->value)
                ->value('id');

        // Les cinq temps sont créés par la migration de KAN-95 : un temps introuvable est une base abîmée. La liste reste
        // servie, sans lui, et l'anomalie est journalisée (revue de la PR)
        if ($filters->suggestSeason !== null && $seasonId === null) {
            Log::warning('Suggestions de chants : catégorie du temps liturgique introuvable.', ['code' => $filters->suggestSeason->value,]);
        }
        $has = 'case when exists (select 1 from song_song_category where song_song_category.song_id = songs.id '
            .'and song_song_category.song_category_id = ?) then 1 else 0 end';
        $parts = [];
        $bindings = [];

        foreach (array_filter([$filters->suggestCategoryId, $seasonId,], fn (?int $id) => $id !== null) as $categoryId) {
            $parts[] = $has;
            $bindings[] = $categoryId;
        }

        $query->selectRaw(($parts === [] ? '0' : implode(' + ', $parts)).' as suggestion_rank', $bindings)
            ->orderByDesc('suggestion_rank');
    }

    // Strophes des chants trouvés par leurs paroles (KAN-101), pour l'extrait montré sous le titre : une requête
    public function loadLyrics(Collection $songs): void
    {
        $songs->load(['sections' => fn ($sections) => $sections->select(['id', 'song_id', 'position', 'lyrics',])]);
    }

    // Texte de recherche (KAN-101) des chants donnés, recalculé depuis la base : à appeler après tout enregistrement qui
    // change les strophes d'un chant ou ce qu'il cite (catégories, livrets, messe chantée) ; le titre, les noms usuels,
    // l'auteur et la cote suivent déjà chaque enregistrement du modèle (SongSearchObserver). Les chants sont verrouillés
    // (par identifiant croissant) avant d'être relus : un chant enregistré au même moment passe avant, et son texte est relu
    // après lui, ou après, et le relit lui-même ; sans ce verrou, un texte calculé sur des strophes déjà remplacées pouvait
    // écraser le sien (revue de la PR). Écrit sans passer par le modèle : ni événement ni `updated_at`
    // Par lots de 200 chants, chacun dans sa transaction : une catégorie très utilisée ne tient pas tous ses chants verrouillés
    // d'un coup (revue de la PR)
    public function refreshSearch(array $songIds): void
    {
        collect($songIds)->unique()->sort()->chunk(200)->each(fn ($chunk) => DB::transaction(fn () => $this->writeSearch(
            Song::query()
                ->whereKey($chunk->values()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->with(['categories', 'libretti', 'massSetting', 'sections',])
                ->get(),
        )));
    }

    // Après un renommage ou une suppression déjà validés (catégorie, livret, messe chantée) : un échec ne change pas la
    // réponse d'une opération réussie (plutôt qu'une erreur 500 après une suppression faite) ; il est journalisé, et le texte
    // se rattrape par `app:refresh-song-search` (revue de la PR)
    public function refreshSearchAfterCommit(array $songIds): void
    {
        try {
            $this->refreshSearch($songIds);
        } catch (Throwable $exception) {
            Log::error('Recherche : texte des chants non recalculé, lancer app:refresh-song-search.', [
                'songs' => $songIds,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    // Tous les chants, ou ceux dont le texte n'a jamais été calculé (`$all` faux : `search_title` NULL), par lots de 200 ;
    // renvoie leur nombre
    public function refreshAllSearch(bool $all = true): int
    {
        $ids = Song::query()->when(!$all, fn (Builder $songs) => $songs->whereNull('search_title'))->orderBy('id')->pluck('id');
        $this->refreshSearch($ids->all());

        return $ids->count();
    }

    /**
     * @return list<int> chants qui portent cette catégorie (KAN-95)
     */
    public function idsWithCategory(int $categoryId): array
    {
        return DB::table('song_song_category')->where('song_category_id', $categoryId)->pluck('song_id')->all();
    }

    /**
     * @return list<int> chants qui ont une page dans ce livret (KAN-96)
     */
    public function idsInLibretto(int $librettoId): array
    {
        return DB::table('song_libretti')->where('libretto_id', $librettoId)->pluck('song_id')->all();
    }

    /**
     * @return list<int> chants de cette messe chantée (KAN-99)
     */
    public function idsWithMassSetting(int $massSettingId): array
    {
        return Song::query()->where('mass_setting_id', $massSettingId)->pluck('id')->all();
    }

    /**
     * @return array<string, \Closure>
     */
    private static function listRelations(): array
    {
        return [
            'categories' => fn ($categories) => $categories->select([
                'song_categories.id',
                'song_categories.name',
                'song_categories.color',
                'song_categories.family',
                'song_categories.code',
            ]),
            // Pages dans les livrets (KAN-96) : la colonne « Livret » et le choix d'un livret, triés par page
            'libretti' => fn ($libretti) => $libretti->select(['libretti.id', 'libretti.name', 'libretti.color',]),
            // Messe chantée (KAN-99) : le filtre et les préférences de la liste (KAN-103)
            'massSetting' => fn ($massSetting) => $massSetting->select(['id', 'name', 'composer',]),
            // Boutons rapides (KAN-100) : liens dans l'ordre de saisie, partitions visibles dans l'ordre de dépôt
            'links' => fn ($links) => $links->select(['id', 'song_id', 'url',])->orderBy('id'),
            'scores' => fn ($scores) => $scores->where('is_masked', false)->select(['id', 'song_id', 'original_name', 'is_masked',]),
        ];
    }

    /**
     * Un mot dans le titre, un nom usuel ou, pour un nombre de 1 à 4 chiffres, la page exacte
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function mainMatch(string $term, ?int $librettoId): array
    {
        $like = $this->likePattern($term);
        $sql = "songs.search_title like ? escape '!' or songs.search_aliases like ? escape '!'";
        $bindings = [$like, $like,];

        if (preg_match('/^\d{1,4}$/', $term) === 1) {
            $sql .= ' or exists (select 1 from song_libretti where song_libretti.song_id = songs.id and song_libretti.page = ?'
                .($librettoId === null ? '' : ' and song_libretti.libretto_id = ?').')';
            $bindings = [...$bindings, (int) $term, ...($librettoId === null ? [] : [$librettoId,]),];
        }

        return ["({$sql})", $bindings,];
    }

    // « % » et « _ » sont cherchés tels quels : échappés par « ! », déclaré dans chaque LIKE (PostgreSQL et SQLite n'ont pas
    // le même caractère d'échappement par défaut)
    private function likePattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_',], ['!!', '!%', '!_',], $term).'%';
    }

    // Titre normalisé, comparé octet par octet, comme le tri de PHP : PostgreSQL trie sinon selon la langue de la base
    // (espaces et ponctuation ignorés), SQLite toujours ainsi
    private function titleOrder(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'songs.search_title collate "C"' : 'songs.search_title';
    }

    private function writeSearch(Collection $songs): void
    {
        $songs->each(fn (Song $song) => Song::query()->whereKey($song->id)->toBase()->update([
            ...SongSearchText::own($song),
            ...SongSearchText::related($song),
        ]));
    }

    public function findById(int $id): Song
    {
        return Song::findOrFail($id);
    }

    // À appeler dans une transaction : deux modifications du même cantique passent l'une après l'autre, la seconde lit
    // les sections après l'enregistrement de la première (sans verrou, leurs positions pourraient s'entrelacer)
    public function findByIdForUpdate(int $id): Song
    {
        return Song::lockForUpdate()->findOrFail($id);
    }

    // Composition d'une messe (KAN-7, KAN-17), dans une transaction : le cantique est verrouillé comme par sa modification
    // (`findByIdForUpdate`), puis ses sections lues. Une modification simultanée du cantique passe donc avant ou après
    // l'écriture de l'ordre de chant, jamais entre la lecture des sections et cette écriture (revue de la PR : une section
    // supprimée entre-temps aurait donné une erreur 500 sur la clé étrangère)
    public function findWithSectionsForUpdate(int $id): Song
    {
        return $this->findByIdForUpdate($id)->load('sections');
    }

    // Fiche du chant (KAN-25) : strophes et catégories (KAN-95)
    public function findWithSections(int $id): Song
    {
        return Song::with([
            'sections',
            'categories',
            'libretti',
            // Messe chantée et ses chants (KAN-99) : la fiche montre les autres chants du groupe
            'massSetting.songs' => fn ($songs) => $songs->select(['id', 'title', 'mass_setting_id',]),
            // Liens et partitions (KAN-100)
            'links' => fn ($links) => $links->orderBy('id'),
            'scores',
        ])->findOrFail($id);
    }

    /**
     * Catégories du chant (KAN-95) : la liste remplace les précédentes. À appeler dans une transaction : les catégories
     * sont verrouillées en lecture avant d'être posées, pour qu'une suppression simultanée (DeleteSongCategoryAction, qui
     * verrouille la catégorie) passe avant ou après. Une catégorie supprimée entre la validation et ce verrou donne un 422
     * sur `category_ids`, et la transaction annule tout l'enregistrement : plutôt qu'une clé étrangère vers une ligne
     * disparue (erreur 500), ou un chant enregistré sans elle sans que le client le sache (revue de la PR).
     *
     * @param  list<int>  $categoryIds
     *
     * @throws ValidationException si une catégorie demandée n'existe plus
     */
    public function setCategories(Song $song, array $categoryIds): void
    {
        $existing = $categoryIds === []
            ? []
            : SongCategory::query()->whereKey($categoryIds)->sharedLock()->pluck('id')->all();

        if (count($existing) !== count($categoryIds)) {
            throw ValidationException::withMessages([
                'category_ids' => ['Une catégorie choisie vient d\'être supprimée : rechargez le chant.',],
            ]);
        }

        $song->categories()->sync($existing);
    }

    /**
     * Pages du chant dans les livrets (KAN-96) : la liste remplace les précédentes. À appeler dans une transaction : comme
     * les catégories, les livrets sont verrouillés en lecture avant d'être posés, pour qu'une suppression simultanée
     * (DeleteLibrettoAction, qui verrouille le livret) passe avant ou après. Un livret supprimé entre la validation et ce
     * verrou donne un 422 sur `libretti`, et la transaction annule tout l'enregistrement. Les lignes passent par le modèle
     * `SongLibretto`, qui pose leur UUID.
     *
     * @param  array<int, int>  $pages  page par identifiant de livret
     */
    public function setLibretti(Song $song, array $pages): void
    {
        $librettoIds = array_keys($pages);
        $existing = $librettoIds === []
            ? []
            : Libretto::query()->whereKey($librettoIds)->sharedLock()->pluck('id')->all();

        if (count($existing) !== count($librettoIds)) {
            throw ValidationException::withMessages([
                'libretti' => ['Un livret choisi vient d\'être supprimé : rechargez le chant.',],
            ]);
        }

        // Les pages actuelles du chant sont lues en une requête : seules les pages changées sont écrites (une page
        // renvoyée telle quelle ne coûte aucune requête), les nouvelles sont créées (revue de la PR)
        $current = SongLibretto::query()->where('song_id', $song->id)->get()->keyBy('libretto_id');

        SongLibretto::query()->where('song_id', $song->id)->whereNotIn('libretto_id', $librettoIds)->delete();

        foreach ($pages as $librettoId => $page) {
            $row = $current->get($librettoId);

            if ($row === null) {
                SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $librettoId, 'page' => $page,]);
            } else {
                $row->update(['page' => $page,]);
            }
        }
    }

    /**
     * Liens du chant (KAN-100) : la liste remplace les précédents, dans l'ordre de saisie. Le type (YouTube ou autre) est
     * déduit de chaque adresse ; les deux types existent (migration de KAN-100), recréés au besoin.
     *
     * @param  list<string>  $urls
     */
    public function setLinks(Song $song, array $urls): void
    {
        $song->links()->delete();

        if ($urls === []) {
            return;
        }

        // Les deux types sont lus une fois (revue de la PR) ; un type manquant est recréé, sous l'index unique du nom
        $types = LinkType::query()->whereIn('name', [SongLinkKind::YouTube->typeName(), SongLinkKind::Other->typeName(),])
            ->pluck('id', 'name');

        foreach ($urls as $url) {
            $name = SongLinkKind::fromUrl($url)->typeName();
            $typeId = $types[$name] ??= LinkType::query()->firstOrCreate(['name' => $name,])->id;
            $song->links()->create(['link_id' => $typeId, 'url' => $url,]);
        }
    }

    /**
     * Messe chantée posée sur un chant (KAN-99). À appeler dans une transaction, avant l'écriture : elle est verrouillée en
     * lecture, pour qu'une suppression simultanée (DeleteMassSettingAction, qui la verrouille) passe avant ou après. Une
     * messe chantée supprimée entre la validation et ce verrou donne un 422 sur `mass_setting_id`, et rien n'est enregistré.
     */
    public function lockMassSetting(?int $massSettingId): void
    {
        if ($massSettingId !== null && !MassSetting::query()->whereKey($massSettingId)->sharedLock()->exists()) {
            throw ValidationException::withMessages([
                'mass_setting_id' => ['La messe chantée choisie vient d\'être supprimée : rechargez le chant.',],
            ]);
        }
    }

    public function create(array $data): Song
    {
        return Song::create($data);
    }

    public function update(Song $song, array $data): Song
    {
        $song->update($data);

        return $song->fresh();
    }

    // Les lignes des partitions partent avec le chant (clé étrangère en cascade) ; leurs fichiers sont retirés par
    // DeleteSongAction, une fois la suppression validée (KAN-100)
    public function delete(Song $song): void
    {
        $song->delete();
    }

    // La violation d'unicité vient-elle de l'index de `songs.reference` ? Son nom figure dans le message sous PostgreSQL
    // (et MySQL), la colonne `songs.reference` sous SQLite. Les autres contraintes uniques (uuid du cantique ou d'une section)
    // ne sont pas une référence déjà prise.
    public function isReferenceViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::REFERENCE_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'songs.reference');
    }
}
