<?php

namespace App\DTOs\Mass;

use App\Enums\MassElementKind;

// Élément de la structure des messes envoyé par « Réglages des messes » (KAN-107) : `id` pour un élément existant, `null`
// pour un nouveau. Ce qu'il accepte est déjà ramené à son type (un chant accepte toujours un chant, un autre élément un texte)
final readonly class MassStructureElementDTO
{
    public function __construct(
        public ?int $id,
        public string $label,
        public MassElementKind $kind,
        public ?int $categoryId,
        public bool $sundayOnly,
        public bool $allowsSong,
        public bool $allowsText,
    ) {}
}
