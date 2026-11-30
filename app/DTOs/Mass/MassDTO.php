<?php

namespace App\DTOs\Mass;

use App\Enums\LiturgicalCycle;
use Carbon\CarbonImmutable;

// Champs d'une messe saisis à la création et à la modification (KAN-21) : date, nom liturgique et cycle
class MassDTO
{
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $liturgicalName,
        public readonly LiturgicalCycle $cycle,
    ) {}
}
