<?php

namespace App\Actions\Document;

use App\DTOs\Document\DocumentInfoDTO;
use App\Repositories\DocumentRepository;
use App\Services\DocumentFilingService;
use Illuminate\Support\Facades\DB;

// Titre, description, catégorie et événement lié d'un document
readonly class UpdateDocumentInfoAction
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentFilingService $filing,
    ) {}

    public function __invoke(int $id, DocumentInfoDTO $info, int $version, int $userId): void
    {
        DB::transaction(function () use ($id, $info, $version, $userId): void {
            $document = $this->documents->findForUpdate($id);
            $this->filing->ensureCurrent($document, $version);
            $this->documents->update($document, [
                ...$this->filing->attributes($info),
                'version'    => $document->version + 1,
                'updated_by' => $userId,
            ]);
        });
    }
}
