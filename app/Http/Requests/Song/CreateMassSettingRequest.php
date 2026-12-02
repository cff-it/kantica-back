<?php

namespace App\Http\Requests\Song;

use App\Models\MassSetting;

class CreateMassSettingRequest extends MassSettingRequest
{
    // Second contrôle du rôle (admin, MassSettingPolicy::create), après celui de la route
    public function authorize(): bool
    {
        return $this->user()->can('create', MassSetting::class);
    }

    protected function massSettingIdToIgnore(): ?int
    {
        return null;
    }
}
