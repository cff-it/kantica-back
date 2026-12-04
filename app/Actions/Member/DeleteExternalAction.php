<?php

namespace App\Actions\Member;

use App\Repositories\ExternalRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un externe (KAN-115). Verrouillé avant d'être supprimé : une modification simultanée passe avant ou après (404)
readonly class DeleteExternalAction
{
    public function __construct(private ExternalRepository $externals) {}

    public function __invoke(int $id): void
    {
        DB::transaction(fn () => $this->externals->delete($this->externals->findByIdForUpdate($id)));
    }
}
