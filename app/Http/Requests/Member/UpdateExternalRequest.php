<?php

namespace App\Http\Requests\Member;

use App\Models\External;
use App\Repositories\ExternalRepository;

// Modification d'un externe (KAN-115) : toute sa fiche est remplacée
class UpdateExternalRequest extends ExternalRequest
{
    // L'externe est lu ici, avant la validation : un externe inconnu donne un 404 même quand la fiche est invalide. Le droit est
    // déjà contrôlé par la route (403 avant tout 404)
    public function authorize(ExternalRepository $externals): bool
    {
        $externals->findById((int) $this->route('external'));

        return $this->user()->can('update', External::class);
    }

    protected function externalId(): ?int
    {
        return (int) $this->route('external');
    }
}
