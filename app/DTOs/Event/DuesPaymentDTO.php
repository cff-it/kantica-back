<?php

namespace App\DTOs\Event;

// Paiement saisi par qui suit les cotisations (KAN-120) : la personne qui paie, le montant en ariary, la date du paiement
// (« 2026-12-05 ») et un commentaire facultatif
class DuesPaymentDTO
{
    public function __construct(
        public readonly int $eventId,
        public readonly int $memberId,
        public readonly int $amount,
        public readonly string $paidOn,
        public readonly ?string $comment,
        public readonly int $recordedBy,
    ) {}
}
