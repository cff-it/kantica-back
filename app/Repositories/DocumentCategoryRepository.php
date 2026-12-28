<?php

namespace App\Repositories;

use App\Models\DocumentCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class DocumentCategoryRepository
{
    // Dans l'ordre de leur création : « Vie courante » et « Événementiel » d'abord. `documents_count` compte aussi les
    // brouillons : il décide de la suppression
    public function all(): Collection
    {
        return DocumentCategory::query()->withCount('documents')->orderBy('id')->get();
    }

    public function find(int $id): DocumentCategory
    {
        return DocumentCategory::findOrFail($id);
    }

    public function findForUpdate(int $id): DocumentCategory
    {
        return DocumentCategory::lockForUpdate()->findOrFail($id);
    }

    // À appeler dans la transaction qui classe un document : une suppression de la catégorie passe avant (null) ou après
    public function lockForDocument(int $id): ?DocumentCategory
    {
        return DocumentCategory::sharedLock()->find($id);
    }

    public function create(string $name): DocumentCategory
    {
        return DocumentCategory::create(['name' => $name,])->loadCount('documents');
    }

    public function rename(DocumentCategory $category, string $name): DocumentCategory
    {
        $category->update(['name' => $name,]);

        return $category->loadCount('documents');
    }

    public function hasDocuments(DocumentCategory $category): bool
    {
        return $category->documents()->exists();
    }

    public function delete(DocumentCategory $category): void
    {
        $category->delete();
    }

    // Comparaison en PHP, sans casse ni accents, comme les catégories de chants (SongCategoryRepository)
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return DocumentCategory::query()
            ->when($exceptId !== null, fn ($categories) => $categories->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation vient-elle du nom ? Nom de l'index sous PostgreSQL, colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), 'document_categories_name_unique')
            || str_contains($exception->getMessage(), 'document_categories.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower($name));
    }
}
