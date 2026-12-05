<?php

namespace App\DTOs\Mass;

// Diapositive ajoutée (KAN-126) : posée derrière la diapositive `after` (UUID en minuscules ; `null` : au début), avec ses
// objets dans l'ordre d'empilement, tels que validés par CreateMassSlideRequest
final readonly class CreateMassSlideDTO
{
    /**
     * @param  list<array<string, mixed>>  $objects
     */
    public function __construct(
        public int $massId,
        public ?string $after,
        public array $objects,
    ) {}
}
