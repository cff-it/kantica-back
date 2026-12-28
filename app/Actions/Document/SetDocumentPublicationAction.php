<?php

namespace App\Actions\Document;

use App\Enums\DocumentKind;
use App\Repositories\DocumentRepository;
use App\Support\DocumentContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// « Publier » ou « Repasser en brouillon ». Publier de nouveau garde la première date ; un document vide ne se publie pas
readonly class SetDocumentPublicationAction
{
    public function __construct(private DocumentRepository $documents) {}

    public function __invoke(int $id, bool $published): void
    {
        DB::transaction(function () use ($id, $published): void {
            $document = $this->documents->findForUpdate($id);

            if ($published && $document->kind === DocumentKind::Written && DocumentContent::isBlank($document->content)) {
                throw ValidationException::withMessages(['published' => ['Ce document est vide : rédigez-le avant de le publier.',],]);
            }

            $this->documents->update($document, ['published_at' => $published ? ($document->published_at ?? now()) : null,]);
        });
    }
}
