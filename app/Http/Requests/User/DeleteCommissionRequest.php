<?php

namespace App\Http\Requests\User;

use App\Repositories\CommissionRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteCommissionRequest extends FormRequest
{
    // La commission est lue ici (404 si elle n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(CommissionRepository $commissions): bool
    {
        $commissions->findById((int) $this->route('commission'));

        return $this->user()->can('manage-rights');
    }

    public function rules(): array
    {
        return [];
    }
}
