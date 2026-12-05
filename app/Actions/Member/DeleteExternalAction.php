<?php

namespace App\Actions\Member;

use App\Repositories\ExternalRepository;
use App\Services\EventHistoryService;
use Illuminate\Support\Facades\DB;

// Suppression d'un externe (KAN-115). Verrouillé avant d'être supprimé : une modification simultanée passe avant ou après (404).
// Il quitte les invités et les présents des événements où il figurait : chacun le dit dans son historique (KAN-123), au nom de
// `$authorId`. Ces événements sont verrouillés avant lui, dans l'ordre des inscriptions et des saisies des présences
readonly class DeleteExternalAction
{
    public function __construct(
        private ExternalRepository $externals,
        private EventHistoryService $history,
    ) {}

    public function __invoke(int $id, int $authorId): void
    {
        DB::transaction(function () use ($id, $authorId) {
            $this->history->lockEventsOfExternal($id);
            $external = $this->externals->findByIdForUpdate($id);
            $this->history->recordExternalDeleted($external, $authorId, now());
            $this->externals->delete($external);
        });
    }
}
