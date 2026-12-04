<?php

namespace App\Http\Requests\User;

use App\DTOs\User\SetCommissionRightsDTO;
use App\Http\Requests\Concerns\ValidatesRights;
use App\Repositories\CommissionRepository;
use Illuminate\Foundation\Http\FormRequest;

// Droits d'une commission (KAN-114) : la liste complète, cochée par l'admin dans le tableau des droits
class SetCommissionRightsRequest extends FormRequest
{
    use ValidatesRights;

    // La commission est lue ici, avant la validation (404 même avec une liste invalide) ; le droit est déjà contrôlé par la
    // route
    public function authorize(CommissionRepository $commissions): bool
    {
        $commissions->findById((int) $this->route('commission'));

        return $this->user()->can('manage-rights');
    }

    public function rules(): array
    {
        return $this->rightsRules();
    }

    public function messages(): array
    {
        return $this->rightsMessages();
    }

    public function toDTO(): SetCommissionRightsDTO
    {
        return new SetCommissionRightsDTO(
            commissionId: (int) $this->route('commission'),
            rights: $this->rights(),
        );
    }
}
