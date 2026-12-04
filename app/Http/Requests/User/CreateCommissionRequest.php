<?php

namespace App\Http\Requests\User;

class CreateCommissionRequest extends CommissionRequest
{
    // Second contrôle (admin, RightsPolicy), après celui de la route
    public function authorize(): bool
    {
        return $this->user()->can('manage-rights');
    }

    protected function commissionIdToIgnore(): ?int
    {
        return null;
    }
}
