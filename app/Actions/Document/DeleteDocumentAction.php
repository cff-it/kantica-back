<?php

namespace App\Actions\Document;

use App\Repositories\DocumentRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un document, et de son fichier une fois la suppression validée
readonly class DeleteDocumentAction
{
    public function __construct(private DocumentRepository $documents) {}

    public function __invoke(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $document = $this->documents->findForUpdate($id);
            $this->documents->delete($document);

            DB::afterCommit(fn () => $this->documents->deleteFile($document->file_path));
        });
    }
}
