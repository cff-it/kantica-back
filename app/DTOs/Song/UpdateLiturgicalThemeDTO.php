<?php

namespace App\DTOs\Song;

class UpdateLiturgicalThemeDTO
{
    /**
     * @param  string  $color  couleur « #rrggbb », en minuscules
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $color,
    ) {}
}
