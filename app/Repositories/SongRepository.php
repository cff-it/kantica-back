<?php

namespace App\Repositories;

use App\Enums\SongLinkKind;
use App\Models\Libretto;
use App\Models\LinkType;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLibretto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SongRepository
{
    // Index unique de `songs.reference` (migration 2026_11_29_000000, KAN-13)
    public const string REFERENCE_UNIQUE_INDEX = 'songs_reference_unique';

    public function all(): Collection
    {
        return Song::orderBy('title')->get();
    }

    // Répertoire (US-04) : les seules colonnes affichées ou cherchées par la liste (les noms usuels de KAN-98), sans tri SQL
    // (ListSongsAction trie en PHP, sans casse ni accents), et les catégories (KAN-95) de tous les chants en une seule
    // requête
    public function allForList(): Collection
    {
        return Song::query()
            ->select(['id', 'title', 'author', 'reference', 'aliases', 'mass_setting_id',])
            ->with(['categories' => fn ($categories) => $categories->select([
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
            ])
            ->get();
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

    // Les lignes des partitions partent avec le chant (clé étrangère en cascade) ; leurs fichiers, eux, sont retirés du disque
    // une fois le chant supprimé (KAN-100)
    public function delete(Song $song): void
    {
        $paths = $song->scores()->pluck('path')->all();
        $song->delete();

        if ($paths !== []) {
            Storage::disk((string) config('kantica.scores.disk'))->delete($paths);
        }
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
