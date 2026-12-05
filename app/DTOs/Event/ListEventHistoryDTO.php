<?php

namespace App\DTOs\Event;

// Historique des modifications d'un événement (KAN-123) : l'événement, la page, et si les lignes des paiements se lisent
// (droit « suivre les cotisations »)
class ListEventHistoryDTO
{
    public function __construct(
        public readonly int $eventId,
        public readonly bool $withPayments,
        public readonly int $page,
    ) {}
}
