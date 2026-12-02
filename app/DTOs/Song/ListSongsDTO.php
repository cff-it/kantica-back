<?php

namespace App\DTOs\Song;

class ListSongsDTO
{
    /**
     * @param  list<int>  $categoryIds  catégories (KAN-95, plusieurs depuis KAN-102) : « ou » dans une famille, « et » entre
     *                                  familles ; vide pour toutes
     * @param  int|null  $librettoId  livret choisi (KAN-96) : ses chants seulement, triés par page ; null pour tous
     * @param  int|null  $massSettingId  messe chantée (KAN-99) : ses chants seulement ; null pour tous
     * @param  bool  $withScore  avec une partition visible (KAN-102)
     * @param  bool  $withVideo  avec un lien YouTube (KAN-102)
     */
    public function __construct(
        public readonly ?string $search,
        public readonly int $page,
        public readonly array $categoryIds = [],
        public readonly ?int $librettoId = null,
        public readonly ?int $massSettingId = null,
        public readonly bool $withScore = false,
        public readonly bool $withVideo = false,
    ) {}
}
