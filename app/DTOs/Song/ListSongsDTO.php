<?php

namespace App\DTOs\Song;

class ListSongsDTO
{
    /**
     * @param  int|null  $themeId  filtre par thème liturgique (KAN-23), ou null pour tous les thèmes
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly ?int $themeId = null,
    ) {}
}
