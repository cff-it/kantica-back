<?php

namespace App\DTOs\Song;

// Une messe chantée saisie par l'admin (KAN-99) : `id` de la messe chantée modifiée, null à l'ajout
class MassSettingDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly ?string $composer,
    ) {}
}
