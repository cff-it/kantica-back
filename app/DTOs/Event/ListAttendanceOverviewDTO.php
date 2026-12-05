<?php

namespace App\DTOs\Event;

class ListAttendanceOverviewDTO
{
    public function __construct(
        public readonly ?int $typeId,
        public readonly int $page,
    ) {}
}
