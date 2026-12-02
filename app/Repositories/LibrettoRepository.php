<?php

namespace App\Repositories;

use App\Models\Libretto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class LibrettoRepository
{
    // Index unique du nom, posé par la migration 2026_12_02_000002 (KAN-96)
    public const string NAME_UNIQUE_INDEX = 'libretti_name_unique';

    /**
     * Tous les livrets, dans l'ordre de leur création (le premier est celui dont le répertoire montre la page quand aucun
     * livret n'est choisi), avec le nombre de chants de chacun.
     *
     * @return Collection<int, Libretto>
     */
    public function all(): Collection
    {
        return Libretto::query()->orderBy('id')->withCount('songs')->get();
    }

    public function findById(int $id): Libretto
    {
        return Libretto::findOrFail($id);
    }

    // À appeler dans une transaction : la suppression attend qu'un enregistrement de chant qui pose une page dans ce livret
    // se termine (SongRepository::setLibretti le verrouille en lecture), et inversement
    public function findByIdForUpdate(int $id): Libretto
    {
        return Libretto::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): Libretto
    {
        return Libretto::create($data)->loadCount('songs');
    }

    public function update(Libretto $libretto, array $data): Libretto
    {
        $libretto->update($data);

        return $libretto->fresh()->loadCount('songs');
    }

    // Les pages des chants dans ce livret partent avec lui (clé étrangère en cascade) ; les chants restent
    public function delete(Libretto $libretto): void
    {
        $libretto->delete();
    }

    // Le nom est-il déjà pris, sans tenir compte de la casse, des accents ni de la forme Unicode (« livret bleu »,
    // « LIVRET BLEU ») ? Comparaison en PHP, comme les catégories : LOWER() de SQLite ignore les lettres accentuées. Les
    // livrets d'une chorale tiennent en quelques lignes
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return Libretto::query()
            ->when($exceptId !== null, fn ($libretti) => $libretti->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index du nom ? Son nom sous PostgreSQL, sa colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'libretti.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
}
