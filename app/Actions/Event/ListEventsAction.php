<?php

namespace App\Actions\Event;

use App\DTOs\Event\ListEventsDTO;
use App\Repositories\EventRepository;
use Illuminate\Pagination\LengthAwarePaginator;

// Liste des événements (KAN-118), pour tout membre : « À venir » ou « Passés », par type, 20 par page
readonly class ListEventsAction
{
    public const int PER_PAGE = 20;

    public function __construct(private EventRepository $events) {}

    public function __invoke(ListEventsDTO $dto): LengthAwarePaginator
    {
        return $this->events->paginateForList($dto->period, $dto->typeId, $dto->userId, $dto->page, self::PER_PAGE);
    }
}
