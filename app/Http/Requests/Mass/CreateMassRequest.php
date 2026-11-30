<?php

namespace App\Http\Requests\Mass;

use App\Models\Mass;

class CreateMassRequest extends MassRequest
{
    // Création ouverte aux trois rôles (MassPolicy::create) : contrôlée par la route, puis ici, avec la classe
    public function authorize(): bool
    {
        return $this->user()->can('create', Mass::class);
    }
}
