<?php

namespace App\DTOs\Mass;

use App\Enums\MassReadingsStatus;
use App\Models\Mass;

// Messe créée ou copie d'une messe (KAN-21, KAN-24), avec l'issue de la récupération de ses lectures du jour (KAN-109)
final readonly class CreatedMassDTO
{
    public function __construct(
        public Mass $mass,
        public MassReadingsStatus $readings,
    ) {}
}
