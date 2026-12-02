<?php

namespace App\DTOs\Song;

class ListSongsDTO
{
    /**
     * @param  int|null  $categoryId  filtre par catégorie (KAN-95), ou null pour toutes
     * @param  int|null  $librettoId  livret choisi (KAN-96) : ses chants seulement, triés par page ; null pour tous
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly ?int $categoryId = null,
        public readonly ?int $librettoId = null,
    ) {}
}
