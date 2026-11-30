<?php

namespace App\Actions\Mass;

use App\Repositories\MassRepository;

// Suppression d'une messe (KAN-21) : ses parties, leurs cantiques, les ordres de sections et les rôles partent avec elle
// (cascades de la base). Le droit (créateur ou admin, MassPolicy::delete) est contrôlé par DeleteMassRequest : l'Action ne
// le vérifie pas. La messe est supprimée par le modèle, pour que les événements Eloquent suivent. Aucun écran ne l'appelle
// encore
readonly class DeleteMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): void
    {
        $this->masses->delete($this->masses->findById($massId));
    }
}
