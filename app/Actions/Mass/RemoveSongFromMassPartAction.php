<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Cantique retiré d'une partie de messe (KAN-7), avec son ordre de chant : la partie redevient vide. Sans cantique, rien
// ne change (appel idempotent). Ouvert aux trois rôles (MassPolicy::update, sur la route). Renvoie la messe composée
readonly class RemoveSongFromMassPartAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId, int $partId): Mass
    {
        DB::transaction(function () use ($massId, $partId) {
            $this->masses->removePartSong($this->masses->findPartOfMassForUpdate($massId, $partId));
        });

        return $this->masses->findWithComposition($massId);
    }
}
