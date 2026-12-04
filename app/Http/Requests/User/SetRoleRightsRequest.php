<?php

namespace App\Http\Requests\User;

use App\DTOs\User\SetRoleRightsDTO;
use App\Enums\RoleName;
use App\Http\Requests\Concerns\ValidatesRights;
use Illuminate\Foundation\Http\FormRequest;

// Droits du Bureau ou du Membre (KAN-114) : la liste complète. Ceux de l'admin ne se règlent pas (la route n'accepte que
// `bureau` et `membre`)
class SetRoleRightsRequest extends FormRequest
{
    use ValidatesRights;

    // Second contrôle (admin, RightsPolicy), après celui de la route
    public function authorize(): bool
    {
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

    public function toDTO(): SetRoleRightsDTO
    {
        return new SetRoleRightsDTO(
            role: RoleName::from($this->route('role')),
            rights: $this->rights(),
        );
    }
}
