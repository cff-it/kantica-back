<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Enums\MassSlideOrigin;
use App\Enums\MassSlideStatus;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideService;
use App\Support\SlideTemplate;
use Illuminate\Support\Facades\DB;

// « Garder » une diapositive retouchée (KAN-124) : « À mettre à jour », elle garde ses retouches et le changement de sa source
// est pris en compte (« Garder mes retouches ») ; « Retirée de la messe », elle reste, comme une diapositive ajoutée à la main.
// Sans rien en attente, rien ne change. Renvoie les diapositives
readonly class KeepMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideRepository $repository,
    ) {}

    public function __invoke(int $massId, string $slideUuid): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($massId, $slideUuid) {
            $state = $this->slides->find($this->slides->synchronize($massId), $slideUuid);

            if ($state->status === MassSlideStatus::Outdated && $state->source !== null) {
                $this->repository->update($state->slide, ['source_hash' => SlideTemplate::fingerprint($state->source),]);
            } elseif ($state->status === MassSlideStatus::Removed) {
                $this->repository->update($state->slide, [
                    'origin'       => MassSlideOrigin::Added,
                    'mass_part_id' => null,
                    'source_key'   => null,
                    'source_hash'  => null,
                    'retouched'    => false,
                    'moved'        => false,
                ]);
            }

            return $this->slides->synchronize($massId);
        });
    }
}
