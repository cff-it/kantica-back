<?php

namespace App\DTOs\Event;

use Carbon\Carbon;

// Événement saisi par « Nouvel événement » ou « Modifier l'événement » (KAN-12, KAN-117) : type et lieu par leur identifiant,
// responsable par l'identifiant de son compte
class EventDTO
{
    public function __construct(
        public readonly string $name,
        public readonly int $typeId,
        public readonly Carbon $dateStart,
        public readonly ?Carbon $dateEnd,
        public readonly ?int $placeId,
        public readonly ?int $managerId,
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
}
