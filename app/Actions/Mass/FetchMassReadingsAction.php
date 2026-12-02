<?php

namespace App\Actions\Mass;

use App\Enums\MassReadingsStatus;
use App\Models\Mass;
use App\Repositories\MassRepository;
use App\Services\MassReadingsService;
use Illuminate\Validation\ValidationException;

// Lectures du jour d'une messe, à la demande (KAN-109, « Récupérer les lectures du jour ») : récupérées de l'AELF et copiées
// dans ses éléments, en remplaçant celles déjà là. L'AELF qui ne répond pas donne un 503 (AelfUnavailableException) ; un jour
// sans lecture, une messe sans élément qui en reçoive, ou une date changée pendant l'appel, un 422 sur `readings`
readonly class FetchMassReadingsAction
{
    public function __construct(private MassRepository $masses, private MassReadingsService $readings) {}

    public function __invoke(int $massId): Mass
    {
        $status = $this->readings->fill($massId);

        if ($status === MassReadingsStatus::NotNeeded) {
            throw ValidationException::withMessages([
                'readings' => 'Cette messe n\'a aucun élément qui reçoive les lectures du jour (1re lecture, Psaume, 2e lecture, Acclamation, Évangile).',
            ]);
        }

        if ($status === MassReadingsStatus::Missing) {
            throw ValidationException::withMessages(['readings' => 'L\'AELF ne donne pas de lectures pour ce jour.',]);
        }

        if ($status === MassReadingsStatus::Outdated) {
            throw ValidationException::withMessages([
                'readings' => 'La date de la messe a changé pendant la récupération des lectures : réessayez.',
            ]);
        }

        return $this->masses->findWithComposition($massId);
    }
}
