<?php

namespace App\Http\Requests\Mass;

use App\Repositories\MassRepository;

class UpdateMassRequest extends MassRequest
{
    // La messe est lue ici, avant la validation, comme pour les cantiques : une messe inconnue donne un 404 même quand les
    // champs sont invalides. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(MassRepository $masses): bool
    {
        return $this->user()->can('update', $masses->findById((int) $this->route('mass')));
    }
}
