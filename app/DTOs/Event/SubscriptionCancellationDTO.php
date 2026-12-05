<?php

namespace App\DTOs\Event;

// « Annuler mon inscription » (KAN-119) : le message au responsable est obligatoire
class SubscriptionCancellationDTO
{
    public function __construct(
        public readonly int $eventId,
        public readonly int $userId,
        public readonly string $message,
    ) {}
}
