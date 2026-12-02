<?php

namespace App\Http\Requests\Song;

use App\Repositories\MassSettingRepository;

class UpdateMassSettingRequest extends MassSettingRequest
{
    // La messe chantée est lue ici, avant la validation : une messe chantée inconnue donne un 404 même quand les champs sont
    // invalides. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(MassSettingRepository $massSettings): bool
    {
        return $this->user()->can('update', $massSettings->findById((int) $this->route('massSetting')));
    }

    // La messe chantée garde son propre nom, éventuellement avec une autre casse
    protected function massSettingIdToIgnore(): ?int
    {
        return (int) $this->route('massSetting');
    }
}
