<?php

namespace App\Actions\Event;

use App\DTOs\Event\SubscriptionCancellationDTO;
use App\Enums\EventStatus;
use App\Mail\SubscriptionCancelledMail;
use App\Models\Event;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use App\Repositories\MemberRepository;
use App\Services\EventHistoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * « Annuler mon inscription » (KAN-119) : immédiat, jusqu'au début de l'événement, avec un message ; un courriel le transmet au
 * responsable de l'événement (décision du cadrage). Pas de responsable, ou le responsable lui-même qui annule : pas de
 * courriel. Le courriel part après la transaction, par la file d'attente : une annulation refusée n'en envoie aucun.
 * L'annulation est écrite dans l'historique de l'événement (KAN-123) : l'inscription annulée y reste visible.
 */
readonly class CancelOwnSubscriptionAction
{
    public function __construct(
        private EventRepository $events,
        private EventSubscriptionRepository $subscriptions,
        private MemberRepository $members,
        private EventHistoryService $history,
    ) {}

    public function __invoke(SubscriptionCancellationDTO $dto): void
    {
        $event = DB::transaction(function () use ($dto) {
            $event = $this->events->findForUpdate($dto->eventId);
            $subscription = $this->subscriptions->findForUpdate($event->id, $dto->userId);

            if ($subscription === null || $subscription->cancelled_at !== null) {
                throw ValidationException::withMessages([
                    'subscription' => ['Vous n\'avez pas d\'inscription en cours à cet événement.',],
                ]);
            }

            $this->ensureUpcoming($event);
            $before = $this->history->subscriptionState($subscription);
            $now = now();
            $this->subscriptions->cancel($subscription, $dto->message, $now);
            $this->history->recordSubscriptionCancelled($event->id, $dto->userId, $before, $dto->message, $now);

            return $event;
        });

        $this->notifyManager($event, $dto);
    }

    private function ensureUpcoming(Event $event): void
    {
        $message = match ($event->status()) {
            EventStatus::Upcoming  => null,
            EventStatus::Cancelled => 'Cet événement est annulé : votre inscription n\'a plus à être annulée.',
            default                => 'L\'événement a commencé : prévenez directement son responsable.',
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['subscription' => [$message,],]);
        }
    }

    private function notifyManager(Event $event, SubscriptionCancellationDTO $dto): void
    {
        if ($event->manager_id === null || $event->manager_id === $dto->userId) {
            return;
        }

        $people = $this->members->findWithFirstnames([$event->manager_id, $dto->userId,])->keyBy('id');
        $manager = $people->get($event->manager_id);
        $member = $people->get($dto->userId);

        if (!$manager instanceof User || !$member instanceof User || blank($manager->mail)) {
            return;
        }

        Mail::to($manager->mail)->send(new SubscriptionCancelledMail(
            managerFirstName: $manager->firstnames->pluck('first_name')->first() ?? $manager->last_name,
            memberName: trim($member->firstnames->pluck('first_name')->implode(' ').' '.$member->last_name),
            eventName: $event->name,
            eventDate: SubscriptionCancelledMail::formatDate($event->date_start),
            cancellationMessage: $dto->message,
            eventUrl: config('kantica.front_url').'/events/'.$event->uuid,
        ));
    }
}
