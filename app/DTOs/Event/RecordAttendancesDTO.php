<?php

namespace App\DTOs\Event;

class RecordAttendancesDTO
{
    /**
     * @param  list<int>  $presentMemberIds  liste complète des membres présents (les autres sont absents)
     * @param  list<int>|null  $presentExternalIds  liste complète des externes présents (KAN-121) ; null : inchangés
     */
    public function __construct(
        public readonly int $eventId,
        public readonly array $presentMemberIds,
        public readonly ?array $presentExternalIds = null,
    ) {}
}
