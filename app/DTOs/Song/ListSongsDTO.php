<?php

namespace App\DTOs\Song;

use App\Enums\LiturgicalSeason;

class ListSongsDTO
{
    /**
     * @param  list<int>  $categoryIds  catégories (KAN-95, plusieurs depuis KAN-102) : « ou » dans une famille, « et » entre
     *                                  familles ; vide pour toutes
     * @param  int|null  $librettoId  livret choisi (KAN-96) : ses chants seulement, triés par page ; null pour tous
     * @param  int|null  $massSettingId  messe chantée (KAN-99) : ses chants seulement ; null pour tous
     * @param  bool  $withScore  avec une partition visible (KAN-102)
     * @param  bool  $withVideo  avec un lien YouTube (KAN-102)
     * @param  int|null  $suggestCategoryId  suggestions (KAN-108) : catégorie de l'ordinaire de l'élément que l'on remplit
     * @param  LiturgicalSeason|null  $suggestSeason  suggestions (KAN-108) : temps liturgique de la messe
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly array $categoryIds = [],
        public readonly ?int $librettoId = null,
        public readonly ?int $massSettingId = null,
        public readonly bool $withScore = false,
        public readonly bool $withVideo = false,
        public readonly ?int $suggestCategoryId = null,
        public readonly ?LiturgicalSeason $suggestSeason = null,
    ) {}

    // Un contexte de suggestion est donné (choix d'un chant pour un élément d'une messe, KAN-108)
    public function suggests(): bool
    {
        return $this->suggestCategoryId !== null || $this->suggestSeason !== null;
    }
}
