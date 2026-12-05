<?php

namespace App\DTOs\Mass;

// Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125) : la liste complète de ses objets, dans l'ordre
// d'empilement (le premier dessous), telle que validée par UpdateMassSlideRequest
final readonly class UpdateMassSlideDTO
{
    /**
     * @param  list<array<string, mixed>>  $objects
     */
    public function __construct(
        public int $massId,
        public string $slideUuid,
        public array $objects,
    ) {}
}
