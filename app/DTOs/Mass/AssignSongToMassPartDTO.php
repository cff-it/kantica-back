<?php

namespace App\DTOs\Mass;

// Cantique choisi pour une partie de messe (KAN-7)
class AssignSongToMassPartDTO
{
    public function __construct(
        public readonly int $massId,
        public readonly int $partId,
        public readonly int $songId,
    ) {}
}
