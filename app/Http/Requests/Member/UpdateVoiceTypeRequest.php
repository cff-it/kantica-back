<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\VoiceTypeDTO;
use App\Models\Voice;
use App\Repositories\VoiceRepository;

// Renommage d'un type de voix par l'admin (KAN-116) : `{name}` ; le type reste dans son pupitre
class UpdateVoiceTypeRequest extends VoiceTypeRequest
{
    private ?Voice $type = null;

    // Le type est lu ici, avant la validation : un type inconnu donne un 404 même quand le nom est invalide. Le droit est déjà
    // contrôlé par la route (403 avant tout 404)
    public function authorize(VoiceRepository $voices): bool
    {
        $this->type = $voices->findType((int) $this->route('voiceType'));

        return $this->user()->can('manage', Voice::class);
    }

    public function rules(): array
    {
        return $this->nameRules();
    }

    public function messages(): array
    {
        return $this->nameMessages();
    }

    public function toDTO(): VoiceTypeDTO
    {
        return new VoiceTypeDTO(
            id: (int) $this->route('voiceType'),
            voiceGroup: null,
            name: $this->validated('name'),
        );
    }

    protected function voiceGroupId(): ?int
    {
        return $this->type?->vocal_group_id;
    }

    // Le type garde son propre nom, éventuellement avec une autre casse (« leger » corrigé en « Léger »)
    protected function typeIdToIgnore(): ?int
    {
        return (int) $this->route('voiceType');
    }
}
