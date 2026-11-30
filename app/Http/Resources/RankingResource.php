<?php

namespace App\Http\Resources;

use App\DTOs\Ranking\RankingDTO;
use App\DTOs\Ranking\RankingEntryDTO;
use App\Support\Initials;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un classement (KAN-3) : une ligne par rang, du premier au dernier, et la période dans `meta` (« Présences depuis janvier
 * 2023 »). Même format pour tous les classements, pour que le front réutilise son podium.
 *
 * @property RankingDTO $resource
 */
class RankingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_map(fn (RankingEntryDTO $entry) => $this->entry($entry), $this->resource->entries);
    }

    public function with(Request $request): array
    {
        return [
            'meta' => [
                'since' => $this->resource->since,
                'limit' => $this->resource->limit,
            ],
        ];
    }

    /**
     * @return array{rank: int, id: int, first_name: string|null, last_name: string|null, initials: string, total: int}
     */
    private function entry(RankingEntryDTO $entry): array
    {
        $member = $entry->member;
        // Prénoms rejoints, comme la fiche (MemberProfileResource) : « Marie Hélène »
        $firstName = $member->firstnames->isEmpty() ? null : $member->firstnames->pluck('first_name')->implode(' ');

        return [
            'rank'       => $entry->rank,
            'id'         => $member->id,
            'first_name' => $firstName,
            'last_name'  => $member->last_name,
            'initials'   => Initials::of($firstName, $member->last_name),
            'total'      => $entry->total,
        ];
    }
}
