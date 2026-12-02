<?php

namespace App\DTOs\Song;

class CreateSongDTO
{
    /**
     * @param  list<string>  $aliases  noms usuels (KAN-98), aucun possible
     * @param  list<SongSectionDTO>  $sections  sections dans l'ordre de saisie (au moins une : CreateSongRequest l'exige)
     * @param  list<int>  $categoryIds  catégories (KAN-95), aucune possible
     * @param  array<int, int>  $librettoPages  page du chant par identifiant de livret (KAN-96), aucun possible
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $author,
        public readonly ?string $reference,
        public readonly ?string $notes,
        public readonly array $sections,
        public readonly array $aliases = [],
        public readonly array $categoryIds = [],
        public readonly array $librettoPages = [],
    ) {}
}
