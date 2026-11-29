<?php

namespace App\Repositories;

use App\Models\Song;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

class SongRepository
{
    // Index unique de `songs.reference` (migration 2026_11_29_000000, KAN-13)
    private const string REFERENCE_UNIQUE_INDEX = 'songs_reference_unique';

    public function all(): Collection
    {
        return Song::orderBy('title')->get();
    }

    // Répertoire (US-04) : les seules colonnes affichées par la liste, sans tri SQL (ListSongsAction trie en PHP, sans
    // casse ni accents)
    public function allForList(): Collection
    {
        return Song::query()->select(['id', 'title', 'author', 'reference',])->get();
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

    public function findWithSections(int $id): Song
    {
        return Song::with('sections')->findOrFail($id);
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
