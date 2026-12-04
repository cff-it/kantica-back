<?php

namespace App\Actions\Event;

use App\DTOs\Event\AttendanceOverviewDTO;
use App\DTOs\Event\ListAttendanceOverviewDTO;
use App\Repositories\EventRepository;
use App\Repositories\MemberRepository;
use App\Support\ChoirTime;

/**
 * Écran de choix de l'événement des présences (KAN-12) : « À saisir », « À venir » et « Déjà saisis », avec le décompte de
 * chaque groupe. Sept requêtes quel que soit le nombre d'événements : décomptes, un groupe chacun, types et lieux de tous les
 * groupes (KAN-117), effectif de la liste.
 */
readonly class ListAttendanceOverviewAction
{
    public const int PER_PAGE = 20;

    // Seuls les prochains événements s'affichent : « À venir » ne doit pas devenir l'agenda de toute l'année
    public const int UPCOMING_LIMIT = 10;

    public function __construct(
        private EventRepository $events,
        private MemberRepository $members,
    ) {}

    public function __invoke(ListAttendanceOverviewDTO $dto): AttendanceOverviewDTO
    {
        $endOfToday = ChoirTime::endOfToday();
        $toRecord = $this->events->toRecord($endOfToday, $dto->typeId);
        $upcoming = $this->events->upcoming($endOfToday, $dto->typeId, self::UPCOMING_LIMIT);
        $recorded = $this->events->recorded($dto->typeId, $dto->page, self::PER_PAGE, $this->members->attendeeIdsQuery());
        $this->events->loadTypeAndPlace($toRecord->concat($upcoming)->concat($recorded));

        return new AttendanceOverviewDTO(
            toRecord: $toRecord->toBase(),
            upcoming: $upcoming->toBase(),
            recorded: $recorded->toBase(),
            counts: $this->events->overviewCounts($endOfToday, $dto->typeId),
            attendeesCount: $this->members->countAttendees(),
            page: $dto->page,
            perPage: self::PER_PAGE,
        );
    }
}
