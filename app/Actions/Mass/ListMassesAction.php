<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\ListMassesDTO;
use App\Repositories\MassRepository;
use App\Support\ChoirTime;
use Illuminate\Pagination\LengthAwarePaginator;

// Liste des messes (KAN-21, US-16), en deux onglets : « À venir », messe du jour comprise jusqu'à minuit à l'heure de la
// chorale, et « Passées ». 20 messes par page, triées et paginées en SQL
readonly class ListMassesAction
{
    private const int PER_PAGE = 20;

    public function __construct(private MassRepository $masses) {}

    public function __invoke(ListMassesDTO $dto): LengthAwarePaginator
    {
        return $this->masses->paginateForPeriod($dto->period, ChoirTime::today(), $dto->page, self::PER_PAGE);
    }
}
