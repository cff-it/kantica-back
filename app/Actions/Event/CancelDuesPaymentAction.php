<?php

namespace App\Actions\Event;

use App\Repositories\EventDuesRepository;
use App\Repositories\EventRepository;
use Illuminate\Support\Facades\DB;

// « Annuler ce paiement » (KAN-120) : un paiement erroné est annulé, jamais effacé (date et auteur de l'annulation). Une
// seconde annulation ne change rien : la première date reste. Possible même sur un événement annulé ou sans cotisation
// (corriger une erreur reste toujours permis). L'événement est verrouillé, comme à l'enregistrement
readonly class CancelDuesPaymentAction
{
    public function __construct(
        private EventRepository $events,
        private EventDuesRepository $dues,
    ) {}

    public function __invoke(int $eventId, int $paymentId, int $userId): void
    {
        DB::transaction(function () use ($eventId, $paymentId, $userId) {
            $event = $this->events->findForUpdate($eventId);
            $payment = $this->dues->findForUpdate($event->id, $paymentId);

            if ($payment->cancelled_at === null) {
                $this->dues->cancel($payment, $userId, now());
            }
        });
    }
}
