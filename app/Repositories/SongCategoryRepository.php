<?php

namespace App\Repositories;

use App\Enums\SongCategoryFamily;
use App\Models\SongCategory;
use App\Support\SongCategoryOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class SongCategoryRepository
{
    // Index unique (famille, nom) de la migration 2026_12_02_000000 (KAN-95)
    public const string NAME_UNIQUE_INDEX = 'song_categories_family_name_unique';

    // Toutes les catégories, dans l'ordre de l'écran (SongCategoryOrder), avec le nombre de chants de chacune
    public function all(): Collection
    {
        return SongCategoryOrder::apply(SongCategory::query())->withCount('songs')->get();
    }

    /**
     * Nombre de ces catégories qui existent, en une requête (filtres du répertoire, KAN-102)
     *
     * @param  list<int>  $ids
     */
    public function countExisting(array $ids): int
    {
        return $ids === [] ? 0 : SongCategory::query()->whereKey($ids)->count();
    }

    public function findById(int $id): SongCategory
    {
        return SongCategory::findOrFail($id);
    }

    // À appeler dans une transaction : la suppression attend qu'un enregistrement de chant qui pose cette catégorie se
    // termine (SongRepository::setCategories la verrouille en lecture), et inversement
    public function findByIdForUpdate(int $id): SongCategory
    {
        return SongCategory::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): SongCategory
    {
        return SongCategory::create($data)->loadCount('songs');
    }

    public function update(SongCategory $category, array $data): SongCategory
    {
        $category->update($data);

        return $category->fresh()->loadCount('songs');
    }

    // Les chants qui la portaient la perdent, sans autre changement
    public function delete(SongCategory $category): void
    {
        $category->songs()->detach();
        $category->delete();
    }

    // Le nom est-il déjà pris dans cette famille, sans tenir compte de la casse, des accents ni de la forme Unicode
    // (« noël », « NOEL », « Noël ») ? Comparaison en PHP, comme la recherche du répertoire : LOWER() de SQLite ignore les
    // lettres accentuées. Les catégories d'une chorale tiennent en quelques dizaines de lignes
    public function isNameTaken(string $name, SongCategoryFamily $family, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return SongCategory::query()
            ->where('family', $family->value)
            ->when($exceptId !== null, fn ($categories) => $categories->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index (famille, nom) ? Son nom sous PostgreSQL, ses colonnes sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'song_categories.family, song_categories.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower($name));
    }
}
