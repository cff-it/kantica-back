<?php

namespace App\DTOs\Mass;

use App\Enums\MassElementKind;
use App\Enums\ProgramSkipReason;

// Un élément du programme (KAN-5 ; tous les éléments depuis KAN-112) : son rang dans la messe, son libellé, son type, son chant
// (ou aucun) et le résumé de l'ordre de chant ; « Projeter » pour une annonce, une prière ou une antienne. `slidesCount` vaut
// 0 pour un élément que le PPTX ne projette pas, avec la raison (`skipReason`) ; `sung` dit qu'il projette un chant (lien
// « Paroles » du programme public)
class MassProgramPartDTO
{
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $name,
        public readonly ?int $songId,
        public readonly ?string $songTitle,
        public readonly ?string $summary,
        public readonly int $slidesCount,
        public readonly MassElementKind $kind = MassElementKind::Song,
        public readonly bool $projected = false,
        public readonly bool $sung = false,
        public readonly ?ProgramSkipReason $skipReason = null,
    ) {}
}
