<?php

namespace App\Actions\Document;

use App\Models\Document;
use App\Repositories\DocumentRepository;
use Illuminate\Support\Collection;

readonly class ListDocumentsAction
{
    public function __construct(private DocumentRepository $documents) {}

    /**
     * @return Collection<int, Document>
     */
    public function __invoke(bool $withDrafts, ?string $eventUuid): Collection
    {
        return $this->documents->list($withDrafts, $eventUuid);
    }
}
