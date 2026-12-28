<?php

namespace App\Actions\Document;

use App\Enums\DocumentKind;
use App\Repositories\DocumentRepository;
use App\Services\DocumentFilingService;
use App\Support\DocumentContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// « Publier » ou « Repasser en brouillon ». Publier de nouveau garde la première date ; un document vide ne se publie pas.
// La version change aussi : qui modifiait un brouillon ne l'enregistre pas sans savoir que les membres le lisent désormais
readonly class SetDocumentPublicationAction
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentFilingService $filing,
    ) {}

    public function __invoke(int $id, bool $published, int $version): void
    {
        DB::transaction(function () use ($id, $published, $version): void {
            $document = $this->documents->findForUpdate($id);
            $this->filing->ensureCurrent($document, $version);

            if ($published && $document->kind === DocumentKind::Written && DocumentContent::isBlank($document->content)) {
                throw ValidationException::withMessages(['published' => ['Ce document est vide : rédigez-le avant de le publier.',],]);
            }

            if ($published === ($document->published_at !== null)) {
                return;
            }

            $this->documents->update($document, [
                'published_at' => $published ? now() : null,
                'version'      => $document->version + 1,
            ]);
        });
    }
}
