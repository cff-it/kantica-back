<?php

namespace App\DTOs\Song;

use App\Enums\SongCategoryFamily;

// Catégorie saisie par l'admin (KAN-95), à l'ajout (`id` null) et à la modification
class SongCategoryDTO
{
    /**
     * @param  string  $color  couleur « #rrggbb », en minuscules
     * @param  SongCategoryFamily  $family  ordinaire de la liturgie ou thème (un temps liturgique ne se saisit pas)
     */
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly string $color,
        public readonly SongCategoryFamily $family,
    ) {}
}
