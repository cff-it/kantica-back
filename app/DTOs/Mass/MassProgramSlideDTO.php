<?php

namespace App\DTOs\Mass;

// Une diapositive du programme (KAN-5, KAN-19) : le surtitre (« Entrée · Refrain », mis en capitales à l'affichage), les
// lignes des paroles et leur taille en points (voir SlideLyrics). `sourceKey` (KAN-124) situe le texte dans son élément, pour
// que la diapositive enregistrée qui en est partie le retrouve quand la messe change : « song:12:2:1 » (strophe 12, 2e fois
// dans l'ordre de chant, 1re page), « refrain:1 » (refrain du psaume), « text:1 » (texte projeté d'une annonce ou d'une prière)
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
        public readonly string $sourceKey,
    ) {}
}
