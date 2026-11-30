<?php

namespace App\DTOs\Mass;

// Une diapositive du programme (KAN-5, KAN-19) : le surtitre (« Entrée · Refrain », mis en capitales à l'affichage), les
// lignes des paroles et leur taille en points (voir SlideLyrics)
class MassProgramSlideDTO
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly int $partId,
        public readonly string $label,
        public readonly array $lines,
        public readonly int $fontSize,
    ) {}
}
