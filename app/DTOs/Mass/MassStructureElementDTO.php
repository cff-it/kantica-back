<?php

namespace App\DTOs\Mass;

use App\Enums\MassElementKind;
use App\Enums\MassReading;

// Élément de la structure des messes envoyé par « Réglages des messes » (KAN-107) : `id` pour un élément existant, `null`
// pour un nouveau. Ce qu'il accepte est déjà ramené à son type (un chant accepte toujours un chant, un autre élément un texte).
// `reading` (KAN-109) : la lecture du jour qu'il reçoit de l'AELF, ou null ; `setsReading` faux quand la requête ne la porte
// pas (un écran d'avant KAN-109 encore en cache) : un élément existant garde alors la sienne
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
        public ?MassReading $reading = null,
        public bool $setsReading = true,
    ) {}
}
