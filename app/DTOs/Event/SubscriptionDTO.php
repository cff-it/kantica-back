<?php

namespace App\DTOs\Event;

use App\Enums\SubscriptionReason;

// Inscription du compte connecté à un événement (KAN-119) : motif et message facultatifs, invités (identifiants d'externes)
class SubscriptionDTO
{
    /**
     * @param  list<int>  $guestIds
     */
    public function __construct(
        public readonly int $eventId,
        public readonly int $userId,
        public readonly ?SubscriptionReason $reason,
        public readonly ?string $message,
        public readonly array $guestIds,
    ) {}
}
