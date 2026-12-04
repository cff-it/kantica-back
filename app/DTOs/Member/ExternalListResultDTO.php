<?php

namespace App\DTOs\Member;

use App\Models\External;
use Illuminate\Pagination\LengthAwarePaginator;

class ExternalListResultDTO
{
    /**
     * @param  LengthAwarePaginator<int, External>  $externals  page courante, après recherche et filtre de type
     * @param  int  $externalsCount  tous les externes (« 12 externes »), hors recherche et filtre
     * @param  list<array{type: string, count: int}>  $typeCounts  nombre d'externes de chaque type, hors recherche et filtre
     */
    public function __construct(
        public readonly LengthAwarePaginator $externals,
        public readonly int $externalsCount,
        public readonly array $typeCounts,
    ) {}
}
