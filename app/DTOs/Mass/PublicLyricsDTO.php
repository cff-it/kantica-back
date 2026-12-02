<?php

namespace App\DTOs\Mass;

// Paroles d'un cantique dans une messe publique (KAN-11) : la partie, le cantique, puis ses sections cochées dans l'ordre de
// chant de la messe (un refrain répété revient autant de fois)
class PublicLyricsDTO
{
    /**
     * @param  list<array{type: string|null, number: int|null, label: string, text: string}>  $sections  `number` : numéro de la pastille
     *                                                                                                   d'un couplet (fiche du cantique)
     */
    public function __construct(
        public readonly int $partId,
        public readonly string $partName,
        public readonly string $songTitle,
        public readonly ?string $songAuthor,
        public readonly array $sections,
    ) {}
}
