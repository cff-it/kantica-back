<?php

namespace App\DTOs\Song;

use App\Enums\SectionType;

// Une strophe (couplet, refrain ou autre) reçue dans le payload d'un chant. Sans identifiant, la strophe est nouvelle.
// Son numéro (Couplet 1, 2, 3) est saisi, facultatif. `label` : libellé d'une strophe « autre » (« Pont », « Coda »),
// null pour les autres types (KAN-97). Sa position est celle de son rang dans la liste reçue : elle n'est pas portée par
// le DTO.
class SongSectionDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly SectionType $type,
        public readonly ?int $number,
        public readonly string $text,
        public readonly ?string $label = null,
    ) {}
}
