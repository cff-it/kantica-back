<?php

namespace App\Actions\Member;

use App\DTOs\Member\MemberRecordDTO;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Repositories\VoiceRepository;
use App\Services\VoiceTypeService;
use Illuminate\Support\Facades\DB;

readonly class UpdateMemberProfileAction
{
    public function __construct(
        private UserRepository $users,
        private VoiceRepository $voices,
        private SaveMemberRecordAction $saveRecord,
        private VoiceTypeService $types,
    ) {}

    // Met à jour la fiche de recensement complète d'un autre membre (créée si elle n'existe pas encore). Aucune règle de
    // pupitre : qui gère les membres peut le changer ou le retirer, avec le type de voix. L'email, le statut et la photo ne
    // sont jamais modifiés ici.
    public function __invoke(int $memberId, MemberRecordDTO $dto): User
    {
        $member = $this->users->findRecordById($memberId);
        $voiceGroup = $dto->voiceGroup === null ? null : $this->voices->findGroupByAbbreviation($dto->voiceGroup);

        // Sans clé `voice`, le type de voix reste, sauf si le pupitre change ou part : l'ancien type n'en ferait plus partie
        $keepVoice = !$dto->voiceProvided
            && $voiceGroup !== null
            && $member->profile?->voice_group_id === $voiceGroup->id;

        DB::transaction(function () use ($member, $dto, $voiceGroup, $keepVoice): void {
            if ($keepVoice) {
                $voiceId = $this->types->kept($member->profile->voice_id);
            } else {
                // Sans pupitre, pas de type (la validation refuse un type sans pupitre)
                $voiceId = $voiceGroup === null ? null : $this->types->chosen($voiceGroup, $dto->voice);
            }

            ($this->saveRecord)($member, $dto, $voiceGroup?->id, $voiceId);
        });

        // Rechargé depuis la base : les relations déjà chargées sur $member sont périmées
        return $this->users->findRecordById($memberId);
    }
}
