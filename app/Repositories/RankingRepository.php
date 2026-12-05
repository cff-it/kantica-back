<?php

namespace App\Repositories;

use App\Enums\EventTypeCode;
use App\Enums\MassRoleName;
use App\Models\EventCheck;
use App\Models\MassRoleAssignment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Totaux des classements (KAN-3, KAN-26) : une requête agrégée par classement, un total par membre. Le tri et la coupe (Top 7)
 * se font ensuite en PHP (BuildRankingAction) : l'égalité se départage par l'ordre alphabétique sans casse ni accents, que
 * SQLite et PostgreSQL ne trient pas de la même façon.
 */
class RankingRepository
{
    /**
     * Présences de chaque membre aux **répétitions** datées de `$since` à `$until` (bornes comprises) : les messes, concerts
     * et autres événements ne comptent pas (KAN-122). Seuls les membres de `$memberIds` (sous-requête des identifiants)
     * comptent ; un membre sans présence n'a pas de ligne.
     *
     * @return array<int, int> total par identifiant de membre
     */
    public function attendanceTotals(Carbon $since, Carbon $until, Builder $memberIds): array
    {
        return EventCheck::query()
            ->join('events', 'events.id', '=', 'event_checks.event_id')
            ->join('event_types', 'event_types.id', '=', 'events.event_type_id')
            ->where('event_types.code', EventTypeCode::Repetition->value)
            ->whereBetween('events.date_start', [$since, $until,])
            ->whereIn('event_checks.user_id', $memberIds)
            ->groupBy('event_checks.user_id')
            ->toBase()
            ->selectRaw('event_checks.user_id AS user_id, COUNT(*) AS total')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Messes animées par chaque membre (KAN-26) : affectations du rôle de messe « Animation » aux messes datées de
     * `$sinceDate` à `$untilDate` (jours de la chorale, « 2023-01-01 », bornes comprises). Seuls les membres de
     * `$memberIds` comptent ; un membre sans animation n'a pas de ligne.
     *
     * @return array<int, int> total par identifiant de membre
     */
    public function animationTotals(string $sinceDate, string $untilDate, Builder $memberIds): array
    {
        return MassRoleAssignment::query()
            ->join('masses', 'masses.id', '=', 'mass_role_assignments.mass_id')
            ->join('mass_roles', 'mass_roles.id', '=', 'mass_role_assignments.mass_role_id')
            ->where('mass_roles.name', MassRoleName::Animation->value)
            // Comparaison directe de la colonne (un index sur `date` reste utilisable, comme pour la liste des messes) :
            // la borne haute est le lendemain, exclu, car SQLite range la date avec une heure (« 2026-11-30 00:00:00 »)
            ->where('masses.date', '>=', $sinceDate)
            ->where('masses.date', '<', Carbon::parse($untilDate)->addDay()->toDateString())
            ->whereIn('mass_role_assignments.user_id', $memberIds)
            ->groupBy('mass_role_assignments.user_id')
            ->toBase()
            ->selectRaw('mass_role_assignments.user_id AS user_id, COUNT(*) AS total')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
