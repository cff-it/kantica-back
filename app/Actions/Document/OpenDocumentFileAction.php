<?php

namespace App\Actions\Document;

use App\Models\Document;
use App\Repositories\DocumentRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Ouverture d'un PDF importé par son adresse signée (DocumentFileUrl). Un document repassé en brouillon ne s'ouvre plus par
// une adresse émise quand il était publié
readonly class OpenDocumentFileAction
{
    public function __construct(private DocumentRepository $documents) {}

    public function __invoke(int $id, bool $issuedForDraft): StreamedResponse
    {
        $document = $this->documents->find($id, $issuedForDraft);

        if (!$this->documents->fileExists($document)) {
            throw (new ModelNotFoundException())->setModel(Document::class, [$id,]);
        }

        return $this->documents->fileResponse($document);
    }
}
