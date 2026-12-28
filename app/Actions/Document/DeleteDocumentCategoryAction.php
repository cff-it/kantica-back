<?php

namespace App\Actions\Document;

use App\Models\DocumentCategory;
use App\Repositories\DocumentCategoryRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Suppression d'une catégorie vide : un document a toujours une catégorie. « Événementiel » reste : ses documents peuvent être
// liés à un événement. Verrou pris d'abord : un document classé au même moment passe avant (422) ou après (refusé)
readonly class DeleteDocumentCategoryAction
{
    public function __construct(private DocumentCategoryRepository $categories) {}

    public function __invoke(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $category = $this->categories->findForUpdate($id);

            $refusal = match (true) {
                $category->code === DocumentCategory::EVENT_CODE => 'Cette catégorie sert aux documents des événements : elle ne se supprime pas.',
                $this->categories->hasDocuments($category) => 'Cette catégorie contient des documents : classez-les ailleurs d\'abord.',
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['category' => [$refusal,],]);
            }

            $this->categories->delete($category);
        });
    }
}
