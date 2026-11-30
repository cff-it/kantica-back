<?php

namespace App\DTOs\Song;

class CreateLiturgicalThemeDTO
{
    /**
     * @param  string  $color  couleur « #rrggbb », en minuscules
     */
    public function __construct(
        public readonly string $name,
        public readonly string $color,
    ) {}
}
