<?php

namespace App\DTOs\Mass;

use App\Enums\MassReadingsStatus;
use App\Models\Mass;

// Messe modifiée (KAN-21), avec l'issue de la nouvelle récupération de ses lectures du jour quand la modification a changé
// leur jour (KAN-109) ; null sinon
final readonly class UpdatedMassDTO
{
    public function __construct(
        public Mass $mass,
        public ?MassReadingsStatus $readings,
    ) {}
}
