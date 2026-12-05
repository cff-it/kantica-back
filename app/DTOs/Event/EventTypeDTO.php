<?php

namespace App\DTOs\Event;

// Un type de la liste des types d'événements (KAN-117) : sans `id`, il est ajouté
class EventTypeDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly string $color,
        public readonly bool $hidden,
    ) {}
}
