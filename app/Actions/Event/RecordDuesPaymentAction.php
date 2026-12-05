<?php

namespace App\Actions\Event;

use App\DTOs\Event\DuesPaymentDTO;
use App\Models\Event;
use App\Repositories\EventDuesRepository;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use App\Services\EventHistoryService;
use App\Support\Ariary;
use App\Support\DuesSituation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'un paiement de cotisation (KAN-120), par qui suit les cotisations : pour un inscrit (inscription en
 * cours) d'un événement non annulé qui demande une cotisation, jamais au-delà de ce qu'il lui reste à payer (dû de
 * l'inscrit et de ses invités, moins ses paiements non annulés). L'événement est verrouillé le temps de l'écriture, comme
 * pour les inscriptions : un paiement et une inscription modifiée (invités ajoutés ou retirés), ou deux paiements, passent
 * l'un après l'autre, et le reste à payer est lu à jour. Le paiement est écrit dans l'historique de l'événement (KAN-123).
 */
readonly class RecordDuesPaymentAction
{
    public function __construct(
        private EventRepository $events,
        private EventSubscriptionRepository $subscriptions,
        private EventDuesRepository $dues,
        private EventHistoryService $history,
    ) {}

    public function __invoke(DuesPaymentDTO $dto): void
    {
        DB::transaction(function () use ($dto) {
            $event = $this->events->findForUpdate($dto->eventId);
            $this->ensureTakesPayments($event);

            $subscription = $this->subscriptions->findForUpdate($event->id, $dto->memberId);

            if ($subscription === null || $subscription->cancelled_at !== null) {
                throw ValidationException::withMessages([
                    'member_id' => ['Cette personne n\'est pas inscrite à l\'événement.',],
                ]);
            }

            $situation = DuesSituation::of(
                $event,
                $subscription,
                $subscription->guests()->count(),
                $this->dues->paidBy($event->id, $dto->memberId),
            );
            $this->ensureWithinRemaining($dto->amount, $situation->remaining());

            $payment = $this->dues->create([
                'event_id'    => $event->id,
                'user_id'     => $dto->memberId,
                'amount'      => $dto->amount,
                'paid_on'     => $dto->paidOn,
                'comment'     => $dto->comment,
                'recorded_by' => $dto->recordedBy,
            ]);
            $this->history->recordPaymentRecorded($payment, $dto->recordedBy);
        });
    }

    private function ensureTakesPayments(Event $event): void
    {
        $message = match (true) {
            $event->dues_amount === null  => 'Cet événement ne demande pas de cotisation.',
            $event->cancelled_at !== null => 'Cet événement est annulé : il ne prend plus de paiement.',
            default                       => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['dues' => [$message,],]);
        }
    }

    private function ensureWithinRemaining(int $amount, int $remaining): void
    {
        if ($amount <= $remaining) {
            return;
        }

        throw ValidationException::withMessages([
            'amount' => [$remaining === 0
                ? 'Cette personne a déjà tout payé.'
                : 'Le paiement dépasse le reste à payer ('.Ariary::format($remaining).').',],
        ]);
    }
}
