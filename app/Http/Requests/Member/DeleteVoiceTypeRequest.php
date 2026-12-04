<?php

namespace App\Http\Requests\Member;

use App\Models\Voice;
use App\Repositories\VoiceRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteVoiceTypeRequest extends FormRequest
{
    // Le type est lu ici (404 s'il n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(VoiceRepository $voices): bool
    {
        $voices->findType((int) $this->route('voiceType'));

        return $this->user()->can('manage', Voice::class);
    }

    public function rules(): array
    {
        return [];
    }
}
