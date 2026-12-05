<?php

namespace App\Actions\Event;

use App\DTOs\Event\ListEventHistoryDTO;
use App\Repositories\EventHistoryRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Historique des modifications d'un événement (KAN-123, décision Q28) : inscriptions, paiements et présences, du plus récent
 * au plus ancien, 20 lignes par page. Lecture seule : aucune route ne modifie ni ne supprime une ligne (elles partent avec
 * l'événement).
 */
readonly class ListEventHistoryAction
{
    public const int PER_PAGE = 20;

    public function __construct(private EventHistoryRepository $history) {}

    public function __invoke(ListEventHistoryDTO $dto): LengthAwarePaginator
    {
        return $this->history->paginateForEvent($dto->eventId, $dto->withPayments, $dto->page, self::PER_PAGE);
    }
}
