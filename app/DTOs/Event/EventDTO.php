<?php

namespace App\DTOs\Event;

use Carbon\Carbon;

// Événement saisi par « Nouvel événement » ou « Modifier l'événement » (KAN-12, KAN-117) : type et lieu par leur identifiant,
// responsable par l'identifiant de son compte. Inscriptions (KAN-119) : `subscriptionsEnabled` vaut null quand la requête ne
// les porte pas (écran d'avant KAN-119) ; la création prend alors la valeur du type, la modification garde celle de
// l'événement
class EventDTO
{
    public function __construct(
        public readonly string $name,
        public readonly int $typeId,
        public readonly Carbon $dateStart,
        public readonly ?Carbon $dateEnd,
        public readonly ?int $placeId,
        public readonly ?int $managerId,
        public readonly ?bool $subscriptionsEnabled = null,
        public readonly ?Carbon $subscriptionsOpenAt = null,
        public readonly ?Carbon $subscriptionsCloseAt = null,
    ) {}

    /**
     * @return array{name: string, event_type_id: int, date_start: Carbon, date_end: Carbon|null, place_id: int|null, manager_id: int|null}
     */
    public function attributes(): array
    {
        return [
            'name'          => $this->name,
            'event_type_id' => $this->typeId,
            'date_start'    => $this->dateStart,
            'date_end'      => $this->dateEnd,
            'place_id'      => $this->placeId,
            'manager_id'    => $this->managerId,
        ];
    }

    /**
     * Inscriptions saisies, rien si la requête ne les porte pas. Sans inscriptions, les dates sont effacées.
     *
     * @return array{subscriptions_enabled?: bool, subscriptions_open_at?: Carbon|null, subscriptions_close_at?: Carbon|null}
     */
    public function subscriptionAttributes(): array
    {
        if ($this->subscriptionsEnabled === null) {
            return [];
        }

        return [
            'subscriptions_enabled'  => $this->subscriptionsEnabled,
            'subscriptions_open_at'  => $this->subscriptionsEnabled ? $this->subscriptionsOpenAt : null,
            'subscriptions_close_at' => $this->subscriptionsEnabled ? $this->subscriptionsCloseAt : null,
        ];
    }
}
