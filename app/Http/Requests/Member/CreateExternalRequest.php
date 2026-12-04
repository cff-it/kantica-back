<?php

namespace App\Http\Requests\Member;

use App\Models\External;

// Ajout d'un externe (KAN-115)
class CreateExternalRequest extends ExternalRequest
{
    // Second contrôle (droit « gérer les membres »), après celui de la route
    public function authorize(): bool
    {
        return $this->user()->can('create', External::class);
    }

    protected function externalId(): ?int
    {
        return null;
    }
}
