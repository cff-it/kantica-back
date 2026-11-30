<?php

namespace App\Actions\Ranking;

use App\DTOs\Ranking\RankingDTO;
use App\Repositories\MemberRepository;
use App\Repositories\RankingRepository;
use App\Support\ChoirTime;

/**
 * Top 3 de l'animation (KAN-26, US-14) : les membres qui ont animé le plus de messes (rôle de messe « Animation » du MCD,
 * saisi depuis la composition) depuis le 1er janvier 2023 jusqu'au jour en cours (heure de la chorale) : une messe à venir
 * ne compte pas encore. Même période, mêmes membres et même départage que le Top 7 de la présence (décisions du cadrage du
 * 1er décembre 2026), même format de réponse (podium du front).
 */
readonly class GetAnimationRankingAction
{
    public const int LIMIT = 3;

    public function __construct(
        private RankingRepository $rankings,
        private MemberRepository $members,
        private BuildRankingAction $buildRanking,
    ) {}

    public function __invoke(): RankingDTO
    {
        $since = (string) config('kantica.rankings_since');

        $totals = $this->rankings->animationTotals(
            $since,
            ChoirTime::today(),
            $this->members->attendeeIdsQuery(),
        );

        return new RankingDTO(
            entries: ($this->buildRanking)($totals, self::LIMIT),
            since: $since,
            limit: self::LIMIT,
        );
    }
}
