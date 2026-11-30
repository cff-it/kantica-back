<?php

namespace App\DTOs\Mass;

// Une partie du programme (KAN-5) : son rang dans la messe, son nom, son cantique (ou aucun) et le résumé de l'ordre de
// chant. `slidesCount` vaut 0 pour une partie ignorée par le PPTX (sans cantique, ou sans section cochée)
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
    ) {}
}
