<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\AssignVoiceDTO;
use App\Enums\VoicePart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Attribution du pupitre d'un membre par qui gère les membres (US-10, feuille « Attribuer le pupitre ») : le pupitre (S, A, T,
 * B) dans `voice` et, depuis KAN-116, le type de voix dans `type` (son nom dans ce pupitre, ou null). Sans la clé `type`, le
 * type reste tant que le pupitre ne change pas. Le reste de la fiche n'est pas demandé.
 */
class AssignVoiceRequest extends FormRequest
{
    // L'accès (droit « gérer les membres ») est contrôlé par la Policy sur la route
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $voice = $this->input('voice');

        return [
            'voice' => ['required', Rule::enum(VoicePart::class),],
            'type'  => [
                'nullable',
                'string',
                Rule::exists('voices', 'name')->where(fn ($query) => $query->whereIn(
                    'vocal_group_id',
                    fn ($groups) => $groups->select('id')
                        ->from('voice_groups')
                        ->where('abbreviation', is_string($voice) ? $voice : ''),
                )),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'voice.required' => 'Le pupitre est obligatoire.',
            'voice.enum'     => 'Le pupitre doit être S, A, T ou B.',
            'type.string'    => 'Le type de voix doit être un texte.',
            'type.exists'    => 'Ce type de voix n\'existe pas dans le pupitre choisi.',
        ];
    }

    public function toDTO(): AssignVoiceDTO
    {
        return new AssignVoiceDTO(
            memberId: (int) $this->route('member'),
            voice: VoicePart::from($this->input('voice')),
            type: $this->validated('type'),
            typeProvided: $this->exists('type'),
        );
    }
}
