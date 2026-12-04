<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\Enums\MassSlideOrigin;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideService;
use App\Support\SlideTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// « Mettre à jour » une diapositive (KAN-124) : son contenu repart du programme, retouches perdues, et elle suit de nouveau la
// messe seule. Seule une diapositive générée dont la source est encore dans la messe se met à jour. Renvoie les diapositives
readonly class RefreshMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideRepository $repository,
    ) {}

    public function __invoke(int $massId, string $slideUuid): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($massId, $slideUuid) {
            $state = $this->slides->find($this->slides->synchronize($massId), $slideUuid);

            if ($state->source === null) {
                throw ValidationException::withMessages([
                    'slide' => $state->slide->origin === MassSlideOrigin::Added
                        ? 'Cette diapositive a été ajoutée à la main : elle n\'a rien à mettre à jour.'
                        : 'Cette diapositive a été retirée de la messe : elle ne peut plus être mise à jour.',
                ]);
            }

            $this->repository->update($state->slide, [
                'objects'     => SlideTemplate::objects($state->source),
                'source_hash' => SlideTemplate::fingerprint($state->source),
                'retouched'   => false,
            ]);

            return $this->slides->synchronize($massId);
        });
    }
}
