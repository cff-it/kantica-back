<?php

namespace App\DTOs\Mass;

use App\Enums\MassElementKind;
use App\Enums\MassReading;

// Élément ajouté à une messe (KAN-107) : en dernier, avec ce qu'il accepte déjà ramené à son type
final readonly class AddMassPartDTO
{
    public function __construct(
        public int $massId,
        public string $label,
        public MassElementKind $kind,
        public ?int $categoryId,
        public bool $allowsSong,
        public bool $allowsText,
        public ?MassReading $reading = null,
    ) {}
}
