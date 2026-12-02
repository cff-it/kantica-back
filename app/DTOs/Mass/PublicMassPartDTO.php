<?php

namespace App\DTOs\Mass;

use App\Enums\MassElementKind;

// Un élément du programme public (KAN-11, KAN-109 ; déroulé complet depuis KAN-111) : son nom et son type ; son chant projeté
// (titre, auteur, paroles cochées dans l'ordre de chant) ; la référence et le titre de sa lecture du jour (le refrain pour
// le psaume), jamais le texte d'une lecture ; le texte d'une annonce ou d'une prière
final readonly class PublicMassPartDTO
{
    /**
     * @param  list<array{type: string|null, number: int|null, label: string, text: string}>  $sections
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $songTitle,
        public ?string $reference,
        public ?string $readingTitle,
        public MassElementKind $kind = MassElementKind::Song,
        public ?string $songAuthor = null,
        public array $sections = [],
        public ?string $text = null,
    ) {}
}
