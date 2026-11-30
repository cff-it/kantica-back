<?php

namespace App\DTOs\Ranking;

use App\Models\User;

// Une ligne d'un classement : le rang (1 à 7, sans ex-aequo), le membre (avec ses prénoms) et son total
class RankingEntryDTO
{
    public function __construct(
        public readonly int $rank,
        public readonly User $member,
        public readonly int $total,
    ) {}
}
