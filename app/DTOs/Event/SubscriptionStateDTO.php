<?php

namespace App\DTOs\Event;

// Une inscription telle qu'elle était avant un changement (KAN-123) : ce que l'historique compare à ce qui est écrit ensuite.
// Motif en libellé, invités en noms (« Nirina Rabe, Feno Rabe », null sans invité) et en identifiants triés, pour les comparer
class SubscriptionStateDTO
{
    /**
     * @param  list<int>  $guestIds
     */
    public function __construct(
        public readonly bool $active,
        public readonly ?string $reason,
        public readonly ?string $message,
        public readonly array $guestIds,
        public readonly ?string $guests,
    ) {}
}
