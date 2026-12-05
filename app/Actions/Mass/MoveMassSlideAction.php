<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\DTOs\Mass\PlaceMassSlideDTO;
use App\Services\MassSlideService;
use Illuminate\Support\Facades\DB;

/**
 * Diapositive déplacée (KAN-126 : glisser-déposer des miniatures, ou « Annuler » un déplacement), juste derrière `after` (au
 * début sans elle). L'ordre obtenu est exactement celui demandé. Une diapositive générée qui ne suit plus l'ordre du programme
 * devient « déplacée » : elle reste où on l'a mise, derrière la diapositive qui la précède, même quand la messe change ;
 * remise à sa place dans le programme, elle le suit de nouveau. Renvoie les diapositives
 */
readonly class MoveMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
    ) {}

    public function __invoke(PlaceMassSlideDTO $dto): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($dto) {
            $sync = $this->slides->synchronize($dto->massId);
            $slide = $this->slides->find($sync, $dto->slideUuid)->slide;

            return $this->slides->place($sync, $slide, $this->slides->findAfter($sync, $dto->after, $slide));
        });
    }
}
