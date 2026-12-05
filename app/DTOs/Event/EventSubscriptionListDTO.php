<?php

namespace App\DTOs\Event;

use App\Models\EventSubscription;
use Illuminate\Database\Eloquent\Collection;

// Liste des inscrits d'un événement (KAN-119) et ses compteurs : inscriptions en cours, leurs invités, annulations
class EventSubscriptionListDTO
{
    /**
     * @param  Collection<int, EventSubscription>  $subscriptions
     */
    public function __construct(
        public readonly Collection $subscriptions,
        public readonly int $subscriptionsCount,
        public readonly int $guestsCount,
        public readonly int $cancelledCount,
    ) {}
}
