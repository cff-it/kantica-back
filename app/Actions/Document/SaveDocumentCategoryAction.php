<?php

namespace App\Actions\Document;

use App\DTOs\Document\DocumentCategoryDTO;
use App\Models\DocumentCategory;
use App\Repositories\DocumentCategoryRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ajout ou renommage d'une catégorie de documents. Deux ajouts simultanés du même nom passent la validation : l'index unique
// refuse le second, rendu en 422 comme un doublon
readonly class SaveDocumentCategoryAction
{
    public function __construct(private DocumentCategoryRepository $categories) {}

    public function __invoke(DocumentCategoryDTO $dto): DocumentCategory
    {
        try {
            return DB::transaction(fn () => $dto->id === null
                ? $this->categories->create($dto->name)
                : $this->categories->rename($this->categories->findForUpdate($dto->id), $dto->name));
        } catch (UniqueConstraintViolationException $exception) {
            if (!$this->categories->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette catégorie existe déjà.',],]);
        }
    }
}
