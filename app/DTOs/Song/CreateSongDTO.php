<?php

namespace App\DTOs\Song;

class CreateSongDTO
{
    /**
     * @param  list<SongSectionDTO>  $sections  sections dans l'ordre de saisie (au moins une : CreateSongRequest l'exige)
     * @param  list<int>  $themeIds  thèmes liturgiques (KAN-23), aucun possible
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $author,
        public readonly ?string $reference,
        public readonly ?string $notes,
        public readonly array $sections,
        public readonly array $themeIds = [],
    ) {}
}
