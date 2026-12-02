<?php

namespace App\DTOs\Mass;

// Un élément du programme public (KAN-11, KAN-109) : son nom, le titre de son chant quand le PPTX le projette (lien « Paroles »),
// et la référence et le titre de sa lecture du jour (le refrain pour le psaume), jamais son texte
final readonly class PublicMassPartDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $songTitle,
        public ?string $reference,
        public ?string $readingTitle,
    ) {}
}
