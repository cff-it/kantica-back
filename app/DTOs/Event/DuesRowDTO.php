<?php

namespace App\DTOs\Event;

use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Support\DuesSituation;
use Illuminate\Support\Collection;

// Une ligne du tableau des cotisations d'un événement (KAN-120) : l'inscription (membre, nombre d'invités), sa situation et
// tous les paiements de la personne pour l'événement, annulés compris
class DuesRowDTO
{
    /**
     * @param  Collection<int, EventDuesPayment>  $payments
     */
    public function __construct(
        public readonly EventSubscription $subscription,
        public readonly DuesSituation $situation,
        public readonly Collection $payments,
    ) {}
}
