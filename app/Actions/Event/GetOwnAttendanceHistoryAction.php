<?php

namespace App\Actions\Event;

use App\DTOs\Event\AttendanceHistoryDTO;
use App\DTOs\Event\ListOwnAttendanceHistoryDTO;
use App\Repositories\EventRepository;
use App\Support\ChoirTime;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Historique de présence du membre connecté (KAN-22, US-12) : les événements dont les présences ont été saisies
 * (`attendances_recorded_at`), du plus récent au plus ancien, chacun « Présent » ou « Absent » pour lui. Un événement dont
 * la saisie n'a pas été faite n'apparaît pas : son absence ne voudrait rien dire.
 *
 * Décision du cadrage (1er décembre 2026) : l'historique commence à la **première présence** du membre. Les événements
 * d'avant ne comptent pas comme des absences (arrivée dans la chorale, comptes importés après coup) ; un membre sans
 * aucune présence a un historique vide. Les événements à venir n'y sont pas (fin du jour de la chorale).
 *
 * Résumé « 8/10 » : les présences sur les 10 derniers événements de l'historique (moins s'il en a moins), tous types
 * confondus. Total « 149 répétitions depuis janvier 2023 » : même compte que le classement, qui ne retient que les
 * répétitions depuis KAN-122 ; la liste, elle, garde tous les événements.
 */
readonly class GetOwnAttendanceHistoryAction
{
    public const int PER_PAGE = 20;

    public const int RECENT_EVENTS = 10;

    public function __construct(private EventRepository $events) {}

    public function __invoke(ListOwnAttendanceHistoryDTO $dto): AttendanceHistoryDTO
    {
        $endOfToday = ChoirTime::endOfToday();
        $since = (string) config('kantica.rankings_since');
        $presencesSince = $this->events->countRehearsalPresences($dto->userId, ChoirTime::startOfDay($since), $endOfToday);
        $firstPresence = $this->events->firstPresenceDate($dto->userId, $endOfToday);

        if ($firstPresence === null) {
            return new AttendanceHistoryDTO(
                events: new LengthAwarePaginator([], 0, self::PER_PAGE, $dto->page),
                recentPresent: 0,
                recentEvents: 0,
                since: $since,
                presencesSince: $presencesSince,
            );
        }

        $recent = $this->events->recentHistory($dto->userId, $firstPresence, $endOfToday, self::RECENT_EVENTS);

        return new AttendanceHistoryDTO(
            events: $this->events->paginateHistory($dto->userId, $firstPresence, $endOfToday, $dto->page, self::PER_PAGE),
            recentPresent: $recent->where('present', true)->count(),
            recentEvents: $recent->count(),
            since: $since,
            presencesSince: $presencesSince,
        );
    }
}
