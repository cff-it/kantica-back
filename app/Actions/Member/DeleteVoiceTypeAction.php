<?php

namespace App\Actions\Member;

use App\Repositories\VoiceRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un type de voix par l'admin (KAN-116) : les fiches qui le portaient le perdent, leur pupitre reste. Le type est
// verrouillé avant d'être supprimé : une fiche qui le reçoit au même moment passe avant (elle le perd aussitôt) ou après (422)
readonly class DeleteVoiceTypeAction
{
    public function __construct(private VoiceRepository $voices) {}

    public function __invoke(int $id): void
    {
        DB::transaction(fn () => $this->voices->deleteType($this->voices->findTypeForUpdate($id)));
    }
}
