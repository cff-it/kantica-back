<?php

namespace App\DTOs\Song;

class ListSongsDTO
{
    /**
     * @param  int|null  $categoryId  filtre par catégorie (KAN-95), ou null pour toutes
     * @param  int|null  $librettoId  livret choisi (KAN-96) : ses chants seulement, triés par page ; null pour tous
     * @param  int|null  $massSettingId  messe chantée (KAN-99) : ses chants seulement ; null pour tous
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly ?int $categoryId = null,
        public readonly ?int $librettoId = null,
        public readonly ?int $massSettingId = null,
    ) {}
}
