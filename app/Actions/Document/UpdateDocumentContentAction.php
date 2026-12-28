<?php

namespace App\Actions\Document;

use App\Enums\DocumentKind;
use App\Repositories\DocumentRepository;
use App\Services\DocumentFilingService;
use App\Support\DocumentContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// « Enregistrer » de l'éditeur : le contenu complet, déjà contrôlé (DocumentContent). Un document publié change aussitôt pour
// les membres ; il ne peut donc pas devenir vide
readonly class UpdateDocumentContentAction
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentFilingService $filing,
    ) {}

    /**
     * @param  array<string, mixed>  $content
     */
    public function __invoke(int $id, array $content, int $version, int $userId): void
    {
        DB::transaction(function () use ($id, $content, $version, $userId): void {
            $document = $this->documents->findForUpdate($id);

            if ($document->kind !== DocumentKind::Written) {
                throw ValidationException::withMessages(['content' => ['Un PDF importé ne se modifie pas dans l\'éditeur.',],]);
            }

            $this->filing->ensureCurrent($document, $version);

            if ($document->published_at !== null && DocumentContent::isBlank($content)) {
                throw ValidationException::withMessages(['content' => ['Un document publié ne peut pas être vide.',],]);
            }

            $this->documents->update($document, [
                'content'    => $content,
                'version'    => $document->version + 1,
                'updated_by' => $userId,
            ]);
        });
    }
}
