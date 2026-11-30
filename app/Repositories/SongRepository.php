<?php

namespace App\Repositories;

use App\Models\Song;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

class SongRepository
{
    // Index unique de `songs.reference` (migration 2026_11_29_000000, KAN-13)
    public const string REFERENCE_UNIQUE_INDEX = 'songs_reference_unique';

    public function all(): Collection
    {
        return Song::orderBy('title')->get();
    }

    // Répertoire (US-04) : les seules colonnes affichées par la liste, sans tri SQL (ListSongsAction trie en PHP, sans
    // casse ni accents), et les thèmes liturgiques (KAN-23) de tous les cantiques en une seule requête
    public function allForList(): Collection
    {
        return Song::query()
            ->select(['id', 'title', 'author', 'reference',])
            ->with(['themes' => fn ($themes) => $themes->select(['song_themes.id', 'song_themes.name', 'song_themes.color',]),])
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

    // Fiche du cantique (KAN-25) : sections et thèmes liturgiques (KAN-23)
    public function findWithSections(int $id): Song
    {
        return Song::with(['sections', 'themes',])->findOrFail($id);
    }

    /**
     * Thèmes liturgiques du cantique (KAN-23), dans la table de liaison du MCD : la liste remplace les thèmes précédents.
     *
     * @param  list<int>  $themeIds
     */
    public function setThemes(Song $song, array $themeIds): void
    {
        $song->themes()->sync($themeIds);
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
