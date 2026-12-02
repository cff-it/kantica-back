<?php

namespace App\Http\Requests\Mass;

use App\Repositories\MassRepository;
use Illuminate\Foundation\Http\FormRequest;

// Récupération des lectures du jour d'une messe (KAN-109) : comme sa modification (MassPolicy::update, trois rôles). La messe
// est lue ici : une messe inconnue donne un 404 ; le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
class FetchMassReadingsRequest extends FormRequest
{
    public function authorize(MassRepository $masses): bool
    {
        return $this->user()->can('update', $masses->findById((int) $this->route('mass')));
    }

    public function rules(): array
    {
        return [];
    }
}
