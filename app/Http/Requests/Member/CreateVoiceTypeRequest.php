<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\VoiceTypeDTO;
use App\Enums\VoicePart;
use App\Models\Voice;
use App\Repositories\VoiceRepository;
use Illuminate\Validation\Rule;

// Ajout d'un type de voix dans un pupitre par l'admin (KAN-116) : `{voice_group, name}`
class CreateVoiceTypeRequest extends VoiceTypeRequest
{
    // Second contrôle (admin, VoicePolicy), après celui de la route
    public function authorize(): bool
    {
        return $this->user()->can('manage', Voice::class);
    }

    public function rules(): array
    {
        return [
            'voice_group' => ['required', Rule::enum(VoicePart::class),],
            ...$this->nameRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'voice_group.required' => 'Le pupitre est obligatoire.',
            'voice_group.enum'     => 'Le pupitre doit être S, A, T ou B.',
            ...$this->nameMessages(),
        ];
    }

    public function toDTO(): VoiceTypeDTO
    {
        return new VoiceTypeDTO(
            id: null,
            voiceGroup: VoicePart::from($this->validated('voice_group')),
            name: $this->validated('name'),
        );
    }

    protected function voiceGroupId(): ?int
    {
        $part = is_string($this->input('voice_group')) ? VoicePart::tryFrom($this->input('voice_group')) : null;

        return $part === null ? null : ($this->container->make(VoiceRepository::class)->groupIdsByAbbreviation()[$part->value] ?? null);
    }

    protected function typeIdToIgnore(): ?int
    {
        return null;
    }
}
