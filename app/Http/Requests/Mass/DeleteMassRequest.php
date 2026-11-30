<?php

namespace App\Http\Requests\Mass;

use App\Repositories\MassRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteMassRequest extends FormRequest
{
    // Suppression (KAN-21) : le créateur de la messe ou l'admin (MassPolicy::delete, avec la messe). La route ne contrôle que
    // le rôle, avec la classe (403 avant tout 404) ; la messe est lue ici, d'où le 404 d'une messe inconnue
    public function authorize(MassRepository $masses): bool
    {
        return $this->user()->can('delete', $masses->findById((int) $this->route('mass')));
    }

    public function rules(): array
    {
        return [];
    }
}
