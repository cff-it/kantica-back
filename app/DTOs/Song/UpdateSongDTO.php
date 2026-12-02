<?php

namespace App\DTOs\Song;

class UpdateSongDTO
{
    /**
     * @param  list<SongSectionDTO>|null  $sections  liste complète et ordonnée des sections ; null : sections inchangées
     * @param  list<int>|null  $categoryIds  catégories (KAN-95) ; liste vide : le chant n'en a plus ; null : inchangées
     * @param  array<int, int>|null  $librettoPages  page par identifiant de livret (KAN-96) ; vide : aucun ; null : inchangées
     * @param  list<string>|null  $aliases  noms usuels (KAN-98) ; liste vide : aucun ; null : inchangés
     * @param  bool  $setsMassSetting  la requête porte `mass_setting_id` (KAN-99) ; sinon la messe chantée reste
     * @param  int|null  $massSettingId  messe chantée posée quand `setsMassSetting` ; null : aucune
     * @param  list<string>|null  $linkUrls  adresses des liens (KAN-100) ; liste vide : aucun ; null : inchangés
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly ?string $author,
        public readonly ?string $reference,
        public readonly ?string $notes,
        public readonly ?array $sections,
        public readonly ?array $categoryIds = null,
        public readonly ?array $librettoPages = null,
        public readonly ?array $aliases = null,
        public readonly bool $setsMassSetting = false,
        public readonly ?int $massSettingId = null,
        public readonly ?array $linkUrls = null,
    ) {}
}
