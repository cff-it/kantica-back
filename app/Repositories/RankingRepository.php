<?php

namespace App\Repositories;

use App\Models\EventCheck;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Totaux des classements (KAN-3) : une requête agrégée par classement, un total par membre. Le tri et la coupe (Top 7)
 * se font ensuite en PHP (BuildRankingAction) : l'égalité se départage par l'ordre alphabétique sans casse ni accents, que
 * SQLite et PostgreSQL ne trient pas de la même façon.
 */
class RankingRepository
{
    /**
     * Présences de chaque membre aux événements datés de `$since` à `$until` (bornes comprises), tous types confondus.
     * Seuls les membres de `$memberIds` (sous-requête des identifiants) comptent ; un membre sans présence n'a pas de ligne.
     *
     * @return array<int, int> total par identifiant de membre
     */
    public function attendanceTotals(Carbon $since, Carbon $until, Builder $memberIds): array
    {
        return EventCheck::query()
            ->join('events', 'events.id', '=', 'event_checks.event_id')
            ->whereBetween('events.date_start', [$since, $until,])
            ->whereIn('event_checks.user_id', $memberIds)
            ->groupBy('event_checks.user_id')
            ->toBase()
            ->selectRaw('event_checks.user_id AS user_id, COUNT(*) AS total')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
