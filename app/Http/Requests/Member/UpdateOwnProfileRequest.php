<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\MemberProfileDTO;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fiche saisie par le membre lui-même (inscription, « Modifier ma fiche ») : nom, prénom, pupitre et téléphone. Le type de voix
 * (KAN-116, ancienne voix précise S1, A2…) n'en fait plus partie : il est saisi par qui gère les membres (décision du cadrage
 * du lot 7). Une clé `voice` encore envoyée (écran d'avant KAN-116) est ignorée.
 */
class UpdateOwnProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Pupitre obligatoire uniquement si le membre peut encore le modifier (voir UserPolicy)
        $voiceGroupRequirement = $this->user()->can('updateOwnVoice', User::class) ? 'required' : 'nullable';

        return [
            'last_name'   => ['required', 'string', 'max:100',],
            'first_name'  => ['required', 'string', 'max:100',],
            'voice_group' => [$voiceGroupRequirement, 'string', Rule::exists('voice_groups', 'abbreviation'),],
            'phone'       => ['required', 'string', 'max:30',],
        ];
    }

    public function messages(): array
    {
        return [
            'last_name.required'   => 'Le nom est obligatoire.',
            'first_name.required'  => 'Le prénom est obligatoire.',
            'voice_group.required' => 'Le pupitre est obligatoire.',
            'voice_group.exists'   => 'Le pupitre doit être S, A, T ou B.',
            'phone.required'       => 'Le téléphone est obligatoire.',
        ];
    }

    public function toDTO(): MemberProfileDTO
    {
        return new MemberProfileDTO(
            lastName: $this->input('last_name'),
            firstName: $this->input('first_name'),
            voiceGroup: $this->input('voice_group'),
            phone: $this->input('phone'),
        );
    }
}
