<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventSubscription;

/**
 * Situation d'une personne pour la cotisation d'un événement (KAN-120), en ariary : ce qu'elle doit, ce qu'elle a payé
 * (paiements non annulés), le reste à payer et le trop-perçu (à lui rendre).
 *
 * Le dû vaut le montant par personne, pour l'inscrit et chacun de ses invités (décision du cadrage : les invités paient
 * aussi, à la charge du membre qui invite). Rien n'est dû sans cotisation, pour une inscription annulée ou un événement
 * annulé : ce qui a été payé devient alors un trop-perçu.
 */
final readonly class DuesSituation
{
    public function __construct(
        public int $due,
        public int $paid,
    ) {}

    public static function of(Event $event, ?EventSubscription $subscription, int $guestsCount, int $paid): self
    {
        $owes = $event->dues_amount !== null
            && $event->cancelled_at === null
            && $subscription !== null
            && $subscription->cancelled_at === null;

        return new self($owes ? $event->dues_amount * (1 + $guestsCount) : 0, $paid);
    }

    public function remaining(): int
    {
        return max(0, $this->due - $this->paid);
    }

    public function overpaid(): int
    {
        return max(0, $this->paid - $this->due);
    }

    /**
     * @return array{due: int, paid: int, remaining: int, overpaid: int}
     */
    public function toArray(): array
    {
        return [
            'due'       => $this->due,
            'paid'      => $this->paid,
            'remaining' => $this->remaining(),
            'overpaid'  => $this->overpaid(),
        ];
    }
}
