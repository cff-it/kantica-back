<?php

namespace App\Actions\Ranking;

use App\DTOs\Ranking\RankingDTO;
use App\Repositories\MemberRepository;
use App\Repositories\RankingRepository;
use App\Support\ChoirTime;

/**
 * Top 7 de la présence (KAN-3, US-13) : les membres qui ont le plus de présences depuis le 1er janvier 2023 (minuit à l'heure
 * de la chorale) jusqu'à la fin du jour en cours, aux **répétitions** seulement (KAN-122 : « Présence aux répétitions ») ;
 * les messes, concerts et autres événements n'y entrent pas. Seuls comptent les membres de la liste de saisie des
 * présences (actifs et en attente, sans le compte administrateur originel), comme « 5 / 9 présents ».
 *
 * Calcul à la volée, sans cache : le classement suit toute nouvelle saisie. Trois requêtes quel que soit le nombre de
 * membres et d'événements : les totaux, puis les membres candidats et leurs prénoms.
 */
readonly class GetAttendanceRankingAction
{
    public const int LIMIT = 7;

    public function __construct(
        private RankingRepository $rankings,
        private MemberRepository $members,
        private BuildRankingAction $buildRanking,
    ) {}

    public function __invoke(): RankingDTO
    {
        $since = (string) config('kantica.rankings_since');

        $totals = $this->rankings->attendanceTotals(
            ChoirTime::startOfDay($since),
            ChoirTime::endOfToday(),
            $this->members->attendeeIdsQuery(),
        );

        return new RankingDTO(
            entries: ($this->buildRanking)($totals, self::LIMIT),
            since: $since,
            limit: self::LIMIT,
        );
    }
}
