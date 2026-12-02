<?php

namespace App\DTOs\Song;

class ListSongsDTO
{
    /**
     * @param  int|null  $categoryId  filtre par catégorie (KAN-95), ou null pour toutes
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly ?int $categoryId = null,
    ) {}
}
