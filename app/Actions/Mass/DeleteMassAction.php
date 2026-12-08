<?php

namespace App\Actions\Mass;

use App\Repositories\MassRepository;
use App\Repositories\MassSlideImageRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'une messe (KAN-21) : ses parties, leurs cantiques, les ordres de sections et les rôles partent avec elle
// (cascades de la base). Le droit (créateur ou admin, MassPolicy::delete) est contrôlé par DeleteMassRequest : l'Action ne
// le vérifie pas. La messe est supprimée par le modèle, pour que les événements Eloquent suivent. Aucun écran ne l'appelle
// encore. Les images de ses diapositives (KAN-127) partent avec elle : leurs lignes par la cascade, leurs fichiers une fois
// la suppression validée. La messe est verrouillée d'abord, comme par un envoi d'image : un envoi simultané passe avant (son
// fichier part avec les autres) ou après (404, son fichier est retiré)
readonly class DeleteMassAction
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideImageRepository $images,
    ) {}

    public function __invoke(int $massId): void
    {
        DB::transaction(function () use ($massId) {
            $mass = $this->masses->findByIdForUpdate($massId);
            $paths = $this->images->pathsOfMass($mass->id);
            $this->masses->delete($mass);

            if ($paths !== []) {
                DB::afterCommit(fn () => $this->images->deleteFiles($paths));
            }
        });
    }
}
