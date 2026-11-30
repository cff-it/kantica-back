<?php

namespace App\DTOs\Ranking;

class RankingDTO
{
    /**
     * @param  list<RankingEntryDTO>  $entries  du premier au dernier rang
     * @param  string  $since  début de la période (« 2023-01-01 »), à minuit à l'heure de la chorale
     * @param  int  $limit  nombre de rangs du classement (7 pour la présence)
     */
    public function __construct(
        public readonly array $entries,
        public readonly string $since,
        public readonly int $limit,
    ) {}
}
