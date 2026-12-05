<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventAttendanceListDTO;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use App\Repositories\ExternalRepository;
use App\Repositories\MemberRepository;

/**
 * Liste de saisie des présences d'un événement (US-11) : tous les membres actifs et les comptes en attente, chacun avec
 * son état présent ou non. Refusée (422) avant le jour de l'événement (règle du jour J, EnsureAttendancesOpenAction).
 *
 * Depuis KAN-121 : l'en-tête porte le type et le lieu, chaque membre dit s'il est inscrit, et les externes attendus (invités
 * des inscriptions en cours) ou déjà présents suivent, avec le membre qui invite chacun. Les autres externes (un musicien ou
 * un proche venu sans invitation) ne sont pas listés, c'est voulu : l'écran les cherche par `GET /api/externals`, et
 * l'enregistrement accepte tout externe existant.
 */
readonly class ListEventAttendancesAction
{
    public function __construct(
        private EventRepository $events,
        private MemberRepository $members,
        private EventSubscriptionRepository $subscriptions,
        private ExternalRepository $externals,
        private EnsureAttendancesOpenAction $ensureOpen,
    ) {}

    public function __invoke(int $eventId): EventAttendanceListDTO
    {
        $event = $this->events->findForAttendances($eventId);
        ($this->ensureOpen)($event);

        $members = $this->members->allAttendees();
        $present = array_flip($this->events->presentUserIds($eventId));

        // Seuls les membres de la liste comptent : « 5 / 9 présents » ne peut pas dépasser le total affiché
        $presentIds = $members
            ->pluck('id')
            ->filter(fn (int $id) => isset($present[$id]))
            ->values()
            ->all();

        $guestHosts = $this->subscriptions->guestHosts($eventId);
        $presentExternalIds = $this->events->presentExternalIds($eventId);

        return new EventAttendanceListDTO(
            event: $event,
            members: $members,
            presentIds: $presentIds,
            subscribedIds: $this->subscriptions->activeUserIds($eventId),
            externals: $this->externals->findMany(array_values(array_unique([...array_keys($guestHosts), ...$presentExternalIds,]))),
            presentExternalIds: $presentExternalIds,
            guestHosts: $guestHosts,
        );
    }
}
