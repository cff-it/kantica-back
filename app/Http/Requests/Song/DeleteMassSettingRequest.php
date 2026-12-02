<?php

namespace App\Http\Requests\Song;

use App\Repositories\MassSettingRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteMassSettingRequest extends FormRequest
{
    // La messe chantée est lue ici (404 si elle n'existe pas) ; le rôle est déjà contrôlé avec la classe par la route (403
    // avant tout 404)
    public function authorize(MassSettingRepository $massSettings): bool
    {
        return $this->user()->can('delete', $massSettings->findById((int) $this->route('massSetting')));
    }

    public function rules(): array
    {
        return [];
    }
}
