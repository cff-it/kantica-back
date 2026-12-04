<?php

namespace App\Http\Requests\User;

use App\Repositories\CommissionRepository;

class UpdateCommissionRequest extends CommissionRequest
{
    // La commission est lue ici, avant la validation : une commission inconnue donne un 404 même quand le nom est invalide.
    // Le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(CommissionRepository $commissions): bool
    {
        $commissions->findById((int) $this->route('commission'));

        return $this->user()->can('manage-rights');
    }

    // La commission garde son propre nom, éventuellement avec une autre casse (« liturgie » corrigé en « Liturgie »)
    protected function commissionIdToIgnore(): ?int
    {
        return (int) $this->route('commission');
    }
}
