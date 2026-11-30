<?php

namespace App\Http\Requests\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;

// Duplication d'une messe (KAN-24) : mêmes champs et mêmes règles que la création (date, nom liturgique, cycle). La messe
// source est lue ici, avant la validation : une messe inconnue donne un 404 même avec des champs invalides. Dupliquer, c'est
// créer une messe : MassPolicy::create, ouvert aux trois rôles (le rôle est déjà contrôlé par la route, 403 avant tout 404)
class DuplicateMassRequest extends MassRequest
{
    public function authorize(MassRepository $masses): bool
    {
        $masses->findById((int) $this->route('mass'));

        return $this->user()->can('create', Mass::class);
    }
}
