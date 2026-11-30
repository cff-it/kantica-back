<?php

namespace App\DTOs\Event;

// Historique de présence du membre connecté (KAN-22) : son identifiant et la page demandée
class ListOwnAttendanceHistoryDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly int $page,
    ) {}
}
