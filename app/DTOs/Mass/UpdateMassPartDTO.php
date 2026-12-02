<?php

namespace App\DTOs\Mass;

// Élément d'une messe modifié (KAN-107) : son libellé, son texte, ou les deux ; `$hasLabel` et `$hasText` disent ce qui a été
// envoyé (un texte vide est retiré : `$text` vaut null)
final readonly class UpdateMassPartDTO
{
    public function __construct(
        public int $massId,
        public int $partId,
        public bool $hasLabel,
        public ?string $label,
        public bool $hasText,
        public ?string $text,
    ) {}
}
