<?php

namespace App\Actions\Member;

use App\DTOs\Member\AssignVoiceDTO;
use App\Models\User;
use App\Repositories\MemberProfileRepository;
use App\Repositories\UserRepository;
use App\Repositories\VoiceRepository;
use App\Services\VoiceTypeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class AssignVoiceAction
{
    public function __construct(
        private UserRepository $users,
        private VoiceRepository $voices,
        private MemberProfileRepository $profiles,
        private VoiceTypeService $types,
    ) {}

    // Remplace le pupitre d'un membre (un seul par membre) et, si la requête le donne, son type de voix (KAN-116). Sans type
    // demandé, celui de la fiche n'appartient qu'à l'ancien pupitre : il est effacé quand le pupitre change, gardé sinon. Le
    // reste de la fiche n'est pas touché.
    public function __invoke(AssignVoiceDTO $dto): User
    {
        // Lecture légère : la fiche complète n'est chargée qu'une fois, pour la réponse
        $member = $this->users->findPlainById($dto->memberId);

        // Sans fiche, on ne la crée pas à partir du seul pupitre : « Modifier » la fait enregistrer. Un membre ajouté par le
        // bureau a toujours la sienne, même vide (sans pupitre, il le reçoit ici)
        if (!$this->profiles->existsFor($member)) {
            throw ValidationException::withMessages([
                'voice' => 'Ce membre n\'a pas encore de fiche de recensement : utilisez « Modifier » pour la remplir.',
            ]);
        }

        $voiceGroup = $this->voices->findGroupByAbbreviation($dto->voice->value);

        if ($dto->typeProvided) {
            DB::transaction(fn () => $this->profiles->setVoice(
                $member,
                $voiceGroup->id,
                $this->types->chosen($voiceGroup, $dto->type, 'type'),
            ));
        } else {
            // UPDATE conditionnel et atomique : sans effet si le membre a déjà ce pupitre
            $this->profiles->changeVoiceGroup($member, $voiceGroup->id);
        }

        return $this->users->findRecordById($dto->memberId);
    }
}
