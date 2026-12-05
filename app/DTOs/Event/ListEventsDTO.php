<?php

namespace App\DTOs\Event;

// Liste des événements (KAN-118) : période (`upcoming` ou `past`), type, page, et le membre dont on donne la présence
class ListEventsDTO
{
    public function __construct(
        public readonly string $period,
        public readonly ?int $typeId,
        public readonly int $page,
        public readonly int $userId,
    ) {}
}
