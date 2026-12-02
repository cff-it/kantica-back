<?php

namespace App\DTOs\Song;

// Un livret saisi par l'admin (KAN-96) : `id` du livret modifié, null à l'ajout
class LibrettoDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly string $color,
    ) {}
}
