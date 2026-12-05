<?php

namespace App\DTOs\Event;

use App\Models\Event;
use App\Models\EventDuesPayment;
use App\Support\DuesSituation;
use Illuminate\Support\Collection;

// Une cotisation de « Mes cotisations » (KAN-120) : l'événement, la situation du membre et ses paiements non annulés
class MyDuesDTO
{
    /**
     * @param  Collection<int, EventDuesPayment>  $payments
     */
    public function __construct(
        public readonly Event $event,
        public readonly DuesSituation $situation,
        public readonly Collection $payments,
    ) {}
}
