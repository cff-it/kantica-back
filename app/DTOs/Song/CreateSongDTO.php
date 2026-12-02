<?php

namespace App\DTOs\Song;

class CreateSongDTO
{
    /**
     * @param  list<SongSectionDTO>  $sections  sections dans l'ordre de saisie (au moins une : CreateSongRequest l'exige)
     * @param  list<int>  $categoryIds  catégories (KAN-95), aucune possible
     * @param  array<int, int>  $librettoPages  page du chant par identifiant de livret (KAN-96), aucun possible
     * @param  list<string>  $aliases  noms usuels (KAN-98), aucun possible
     * @param  int|null  $massSettingId  messe chantée (KAN-99), aucune possible
     * @param  list<string>  $linkUrls  adresses des liens (KAN-100), aucune possible
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $author,
        public readonly ?string $reference,
        public readonly ?string $notes,
        public readonly array $sections,
        public readonly array $categoryIds = [],
        public readonly array $librettoPages = [],
        public readonly array $aliases = [],
        public readonly ?int $massSettingId = null,
        public readonly array $linkUrls = [],
    ) {}
}
