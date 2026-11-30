<?php

namespace App\Actions\Ranking;

use App\DTOs\Ranking\RankingEntryDTO;
use App\Models\User;
use App\Repositories\MemberRepository;
use App\Support\MemberSortKey;

/**
 * Rangs d'un classement (KAN-3) à partir du total de chaque membre : total décroissant, puis, à égalité, ordre alphabétique
 * du nom puis du prénom, sans casse ni accents (MemberSortKey, celui de la liste des membres ; décision du cadrage du
 * 1er décembre 2026). Les rangs vont de 1 à `$limit`, sans ex-aequo : le podium garde ses trois marches.
 *
 * Seuls les candidats sont lus en base, avec leurs prénoms, en une requête : les membres dont le total atteint celui du
 * dernier rang retenu (les ex-aequo de ce rang se départagent par leur nom).
 */
readonly class BuildRankingAction
{
    public function __construct(private MemberRepository $members) {}

    /**
     * @param  array<int, int>  $totals  total par identifiant de membre (un membre sans total est absent)
     * @return list<RankingEntryDTO>
     */
    public function __invoke(array $totals, int $limit): array
    {
        $totals = array_filter($totals, fn (int $total) => $total > 0);

        if ($totals === [] || $limit < 1) {
            return [];
        }

        $sorted = array_values($totals);
        rsort($sorted);
        $lowestRetained = $sorted[min($limit, count($sorted)) - 1];
        $candidateIds = array_keys(array_filter($totals, fn (int $total) => $total >= $lowestRetained));

        return $this->members->findWithFirstnames($candidateIds)
            ->sortBy(fn (User $member) => [-$totals[$member->id], ...MemberSortKey::of($member),])
            ->take($limit)
            ->values()
            ->map(fn (User $member, int $index) => new RankingEntryDTO(
                rank: $index + 1,
                member: $member,
                total: $totals[$member->id],
            ))
            ->all();
    }
}
