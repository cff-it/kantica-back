<?php

namespace App\Actions\Document;

use App\Models\Document;
use App\Repositories\DocumentRepository;

readonly class ShowDocumentAction
{
    public function __construct(private DocumentRepository $documents) {}

    public function __invoke(int $id, bool $withDrafts): Document
    {
        return $this->documents->find($id, $withDrafts);
    }
}
