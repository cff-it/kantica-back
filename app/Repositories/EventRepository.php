<?php

namespace App\Repositories;

use App\Enums\EventTypeCode;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\EventDuesPayment;
use App\Models\EventExternalCheck;
use App\Models\EventSubscription;
use App\Support\ChoirTime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class EventRepository
{
    // Identifiant de l'événement dont l'adresse porte cet UUID (KAN-117), `null` si aucun ne le porte. Comme pour les messes :
    // UUID rangés en minuscules, et une valeur qui n'est pas un UUID donne `null` sans requête (erreur 500 sous PostgreSQL)
    public function idForUuid(string $uuid): ?int
    {
        if (!Str::isUuid($uuid)) {
            return null;
        }

        $id = Event::query()->where('uuid', Str::lower($uuid))->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Liste des événements (KAN-118), une page : « À venir » (`upcoming` : pas encore finis, donc en cours d'abord, puis du
     * plus proche au plus lointain) ou « Passés » (`past` : finis, du plus récent au plus ancien). Un événement sans date
     * de fin finit avec son jour, à l'heure de la chorale ; un événement annulé reste dans sa période. Chaque événement
     * porte `present_me` (une présence du membre `$userId` existe) et `subscribed_me` (il y a une inscription en cours,
     * KAN-119).
     */
    public function paginateForList(string $period, ?int $typeId, int $userId, int $page, int $perPage): LengthAwarePaginator
    {
        $startOfToday = ChoirTime::startOfToday();
        $now = now();
        $notFinished = fn (EloquentBuilder $events) => $events
            ->where(fn (EloquentBuilder $open) => $open->whereNull('date_end')->where('date_start', '>=', $startOfToday))
            ->orWhere(fn (EloquentBuilder $open) => $open->whereNotNull('date_end')->where('date_end', '>=', $now));

        return $this->ofType($typeId)
            ->with(['type', 'place',])
            ->withExists([
                'checks as present_me'           => fn (EloquentBuilder $checks) => $checks->where('user_id', $userId),
                'subscriptions as subscribed_me' => fn (EloquentBuilder $subscriptions) => $this->activeOf($subscriptions, $userId),
            ])
            ->when(
                $period === 'upcoming',
                fn (EloquentBuilder $events) => $events->where($notFinished)->orderBy('date_start')->orderBy('id'),
                fn (EloquentBuilder $events) => $events->whereNot($notFinished)->orderByDesc('date_start')->orderByDesc('id'),
            )
            ->paginate($perPage, ['*',], 'page', $page)
            // Les liens des pages gardent la période et le type, comme la liste des messes
            ->withQueryString();
    }

    /**
     * Fiche d'un événement (KAN-118) : type, lieu, responsable, nombre d'inscrits et de leurs invités (inscriptions en cours,
     * KAN-119), la présence et l'inscription du membre `$userId`, ce qu'il a payé de la cotisation (`paid_me`, paiements non
     * annulés, KAN-120), et de quoi savoir s'il peut être supprimé (ni présence, ni inscription, même annulée, ni paiement,
     * même annulé).
     */
    public function findForDetail(int $id, int $userId): Event
    {
        return Event::query()
            ->with(['type', 'place', 'manager.firstnames',])
            ->withCount([
                'subscriptions' => fn (EloquentBuilder $subscriptions) => $subscriptions->whereNull('cancelled_at'),
                // Une inscription annulée perd ses invités : tous ceux qui restent sont attendus
                'subscriptionGuests',
            ])
            ->withExists([
                'checks as present_me'           => fn (EloquentBuilder $checks) => $checks->where('user_id', $userId),
                'subscriptions as subscribed_me' => fn (EloquentBuilder $subscriptions) => $this->activeOf($subscriptions, $userId),
                'checks as has_checks',
                'externalChecks as has_external_checks',
                'subscriptions as has_subscriptions',
                'duesPayments as has_payments',
            ])
            ->withSum([
                'duesPayments as paid_me' => fn (EloquentBuilder $payments) => $payments
                    ->where('user_id', $userId)
                    ->whereNull('cancelled_at'),
            ], 'amount')
            ->findOrFail($id);
    }

    // Vrai si l'événement a des présences (de membres ou d'externes, KAN-121), des inscriptions ou des paiements de cotisation
    // (même annulés, KAN-120) : il ne se supprime pas, il s'annule (KAN-117)
    public function hasRecords(int $id): bool
    {
        return EventCheck::query()->where('event_id', $id)->exists()
            || EventExternalCheck::query()->where('event_id', $id)->exists()
            || EventSubscription::query()->where('event_id', $id)->exists()
            || EventDuesPayment::query()->where('event_id', $id)->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Event $event, array $attributes): void
    {
        $event->fill($attributes)->save();
    }

    // « Annuler l'événement » et son retour (KAN-117) : la date de la première annulation est gardée tant qu'il reste annulé
    public function setCancelled(Event $event, bool $cancelled, Carbon $at): void
    {
        $event->cancelled_at = $cancelled ? ($event->cancelled_at ?? $at) : null;
        $event->save();
    }

    public function delete(Event $event): void
    {
        $event->delete();
    }

    // L'événement seul, sans ses inscriptions, paiements ni présences
    public function findWithoutRelations(int $id): Event
    {
        return Event::findOrFail($id);
    }

    // En-tête de la saisie des présences : l'événement, son type et son lieu (KAN-121)
    public function findForAttendances(int $id): Event
    {
        return Event::query()->with(['type', 'place',])->findOrFail($id);
    }

    // Verrouille la ligne de l'événement jusqu'à la fin de la transaction. Toute écriture dans `event_checks` (saisie des
    // présences), dans `event_subscriptions` (KAN-119) et dans `event_dues_payments` (KAN-120) le prend : deux écritures
    // simultanées sur un même événement passent l'une après l'autre
    public function findForUpdate(int $id): Event
    {
        return Event::lockForUpdate()->findOrFail($id);
    }

    /**
     * Verrouille plusieurs événements jusqu'à la fin de la transaction, par identifiant croissant (suppression d'un externe,
     * KAN-123) : deux transactions qui en verrouillent plusieurs les prennent dans le même ordre.
     *
     * @param  list<int>  $ids
     */
    public function lockManyForUpdate(array $ids): void
    {
        if ($ids !== []) {
            Event::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    public function create(array $data): Event
    {
        return Event::create($data);
    }

    // Saisie des présences faite (même à 0 présent) : l'événement passe en « Déjà saisis ». À appeler avec l'événement
    // verrouillé par `findForUpdate`
    public function markAttendancesRecorded(Event $event, Carbon $at): void
    {
        $event->attendances_recorded_at = $at;
        $event->save();
    }

    /**
     * Les trois groupes de l'écran de choix de l'événement (KAN-12) forment une partition : « Déjà saisis » dès que la
     * saisie est posée, sinon « À saisir » jusqu'à la fin du jour en cours et « À venir » après.
     *
     * @return array{to_record: int, upcoming: int, recorded: int}
     */
    public function overviewCounts(Carbon $endOfToday, ?int $typeId): array
    {
        $row = $this->ofType($typeId)
            ->toBase()
            ->selectRaw(
                'COUNT(CASE WHEN attendances_recorded_at IS NULL AND cancelled_at IS NULL AND date_start <= ? THEN 1 END) '
                .'AS to_record, '
                .'COUNT(CASE WHEN attendances_recorded_at IS NULL AND cancelled_at IS NULL AND date_start > ? THEN 1 END) '
                .'AS upcoming, '
                .'COUNT(attendances_recorded_at) AS recorded',
                [$endOfToday, $endOfToday,],
            )
            ->first();

        return [
            'to_record' => (int) $row->to_record,
            'upcoming'  => (int) $row->upcoming,
            'recorded'  => (int) $row->recorded,
        ];
    }

    // « À saisir » : événements passés ou du jour sans saisie, du plus récent au plus ancien ; un événement annulé n'a pas de
    // présences à saisir (KAN-117)
    public function toRecord(Carbon $endOfToday, ?int $typeId): Collection
    {
        return $this->ofType($typeId)
            ->whereNull('attendances_recorded_at')
            ->whereNull('cancelled_at')
            ->where('date_start', '<=', $endOfToday)
            ->orderByDesc('date_start')
            ->orderByDesc('id')
            ->get();
    }

    // « À venir » : les prochains événements sans saisie ni annulation, du plus proche au plus lointain
    public function upcoming(Carbon $endOfToday, ?int $typeId, int $limit): Collection
    {
        return $this->ofType($typeId)
            ->whereNull('attendances_recorded_at')
            ->whereNull('cancelled_at')
            ->where('date_start', '>', $endOfToday)
            ->orderBy('date_start')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * « Déjà saisis » : une page, du plus récent au plus ancien. `present_count` ne compte que les présences des membres
     * de la liste de saisie (`$attendeeIds`), comme « 5 / 9 présents » : jamais au-dessus de l'effectif. Un seul comptage
     * SQL pour toute la page, pas de requête par événement.
     */
    public function recorded(?int $typeId, int $page, int $perPage, EloquentBuilder $attendeeIds): Collection
    {
        return $this->ofType($typeId)
            ->whereNotNull('attendances_recorded_at')
            ->withCount(['checks as present_count' => fn (EloquentBuilder $checks) => $checks->whereIn('user_id', $attendeeIds),])
            ->orderByDesc('date_start')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();
    }

    // Type et lieu de chaque événement des groupes de l'écran « Présences », en deux requêtes pour tous les groupes (KAN-117)
    public function loadTypeAndPlace(Collection $events): void
    {
        $events->load(['type', 'place',]);
    }

    /**
     * Historique de présence d'un membre (KAN-22) : les événements saisis de `$from` à `$until` (bornes comprises), du
     * plus récent au plus ancien, chacun avec `present` (une présence du membre existe). Une page.
     */
    public function paginateHistory(int $userId, Carbon $from, Carbon $until, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->history($userId, $from, $until)->with('type')->paginate($perPage, ['*'], 'page', $page);
    }

    // Les `$limit` derniers événements de l'historique (résumé « 8/10 ») : l'identifiant et `present` suffisent
    public function recentHistory(int $userId, Carbon $from, Carbon $until, int $limit): Collection
    {
        return $this->history($userId, $from, $until, ['events.id',])->limit($limit)->get();
    }

    /**
     * Date du premier événement **saisi** où le membre est présent, jusqu'à `$until` : le début de son historique (null
     * sans présence). Une présence d'un événement dont la saisie n'est pas faite (pointage) ne compte pas : l'événement
     * n'est pas dans l'historique, il ne doit pas en fixer le début (revue de la PR).
     */
    public function firstPresenceDate(int $userId, Carbon $until): ?Carbon
    {
        $first = EventCheck::query()
            ->join('events', 'events.id', '=', 'event_checks.event_id')
            ->where('event_checks.user_id', $userId)
            ->whereNotNull('events.attendances_recorded_at')
            ->where('events.date_start', '<=', $until)
            ->min('events.date_start');

        // Les dates sont rangées dans le fuseau de l'application (UTC)
        return $first === null ? null : Carbon::parse($first, config('app.timezone'));
    }

    // Présences d'un membre aux répétitions datées de `$since` à `$until`, comme le Top 7 (KAN-122) : « 149 répétitions »
    public function countRehearsalPresences(int $userId, Carbon $since, Carbon $until): int
    {
        return EventCheck::query()
            ->join('events', 'events.id', '=', 'event_checks.event_id')
            ->join('event_types', 'event_types.id', '=', 'events.event_type_id')
            ->where('event_checks.user_id', $userId)
            ->where('event_types.code', EventTypeCode::Repetition->value)
            ->whereBetween('events.date_start', [$since, $until,])
            ->count();
    }

    /**
     * @param  list<string>  $columns
     */
    private function history(int $userId, Carbon $from, Carbon $until, array $columns = ['events.*',]): EloquentBuilder
    {
        return Event::query()
            ->select($columns)
            ->whereNotNull('attendances_recorded_at')
            ->whereBetween('date_start', [$from, $until,])
            ->withExists(['checks as present' => fn (EloquentBuilder $checks) => $checks->where('user_id', $userId),])
            ->orderByDesc('date_start')
            ->orderByDesc('id');
    }

    private function ofType(?int $typeId): EloquentBuilder
    {
        return Event::query()->when($typeId !== null, fn (EloquentBuilder $query) => $query->where('event_type_id', $typeId));
    }

    // Inscription en cours (non annulée) du membre `$userId` (KAN-119)
    private function activeOf(EloquentBuilder $subscriptions, int $userId): EloquentBuilder
    {
        return $subscriptions->where('user_id', $userId)->whereNull('cancelled_at');
    }

    /**
     * Identifiants des membres présents à l'événement.
     *
     * @return list<int>
     */
    public function presentUserIds(int $eventId): array
    {
        return EventCheck::where('event_id', $eventId)->pluck('user_id')->all();
    }

    /**
     * @param  list<int>  $userIds
     */
    public function addAttendances(int $eventId, array $userIds, Carbon $dateIn): void
    {
        if ($userIds === []) {
            return;
        }

        // insertOrIgnore : une présence déjà écrite (par un chemin qui ne prend pas le verrou) donne le résultat voulu,
        // elle ne doit pas faire échouer toute la saisie
        EventCheck::insertOrIgnore(array_map(fn (int $userId) => [
            'event_id'   => $eventId,
            'user_id'    => $userId,
            'date_in'    => $dateIn,
            'created_at' => $dateIn,
            'updated_at' => $dateIn,
        ], $userIds));
    }

    /**
     * @param  list<int>  $userIds
     */
    public function removeAttendances(int $eventId, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        EventCheck::where('event_id', $eventId)->whereIn('user_id', $userIds)->delete();
    }

    /**
     * Identifiants des externes présents à l'événement (KAN-121).
     *
     * @return list<int>
     */
    public function presentExternalIds(int $eventId): array
    {
        return EventExternalCheck::where('event_id', $eventId)->pluck('external_id')->map(intval(...))->all();
    }

    /**
     * Événements où l'externe est présent (historique de sa suppression, KAN-123).
     *
     * @return list<int>
     */
    public function eventIdsWithExternalPresent(int $externalId): array
    {
        return EventExternalCheck::where('external_id', $externalId)->orderBy('event_id')->pluck('event_id')->map(intval(...))->all();
    }

    /**
     * @param  list<int>  $externalIds
     */
    public function addExternalAttendances(int $eventId, array $externalIds, Carbon $now): void
    {
        if ($externalIds === []) {
            return;
        }

        // Comme pour les membres : une présence déjà écrite ne fait pas échouer la saisie
        EventExternalCheck::insertOrIgnore(array_map(fn (int $externalId) => [
            'event_id'    => $eventId,
            'external_id' => $externalId,
            'created_at'  => $now,
            'updated_at'  => $now,
        ], $externalIds));
    }

    /**
     * @param  list<int>  $externalIds
     */
    public function removeExternalAttendances(int $eventId, array $externalIds): void
    {
        if ($externalIds === []) {
            return;
        }

        EventExternalCheck::where('event_id', $eventId)->whereIn('external_id', $externalIds)->delete();
    }
}
