<?php

namespace App\Actions\Event;

use App\Repositories\EventDuesRepository;
use App\Repositories\EventRepository;
use App\Services\EventHistoryService;
use Illuminate\Support\Facades\DB;

// « Annuler ce paiement » (KAN-120) : un paiement erroné est annulé, jamais effacé (date et auteur de l'annulation). Une
// seconde annulation ne change rien : la première date reste. Possible même sur un événement annulé ou sans cotisation
// (corriger une erreur reste toujours permis). L'événement est verrouillé, comme à l'enregistrement. L'annulation est écrite
// dans l'historique de l'événement (KAN-123), la seconde non
readonly class CancelDuesPaymentAction
{
    public function __construct(
        private EventRepository $events,
        private EventDuesRepository $dues,
        private EventHistoryService $history,
    ) {}

    public function __invoke(int $eventId, int $paymentId, int $userId): void
    {
        DB::transaction(function () use ($eventId, $paymentId, $userId) {
            $event = $this->events->findForUpdate($eventId);
            $payment = $this->dues->findForUpdate($event->id, $paymentId);

            if ($payment->cancelled_at === null) {
                $now = now();
                $this->dues->cancel($payment, $userId, $now);
                $this->history->recordPaymentCancelled($payment, $userId, $now);
            }
        });
    }
}
