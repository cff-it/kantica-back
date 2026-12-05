<?php

namespace App\Actions\Member;

use App\DTOs\Member\CreateMemberDTO;
use App\Enums\RoleName;
use App\Mail\MemberInvitationMail;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Repositories\VoiceRepository;
use App\Services\VoiceTypeService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class CreateMemberAction
{
    public function __construct(
        private UserRepository $users,
        private VoiceRepository $voices,
        private SaveMemberRecordAction $saveRecord,
        private VoiceTypeService $types,
    ) {}

    // Crée le compte (directement actif, rôle membre) avec sa fiche de recensement, puis invite le membre par mail avec le
    // mot de passe généré, s'il a une adresse. La fiche est écrite comme à la modification (SaveMemberRecordAction) ; seuls
    // le nom et le prénom sont obligatoires.
    public function __invoke(CreateMemberDTO $dto): User
    {
        $record = $dto->record;
        $voiceGroup = $record->voiceGroup === null ? null : $this->voices->findGroupByAbbreviation($record->voiceGroup);

        // Sans symbole : le mot de passe est lu dans un mail puis recopié, et il n'est écrit nulle part en clair. Un compte sans
        // email en reçoit un aussi (colonne obligatoire), que personne ne connaît : sans adresse, aucune connexion possible
        $password = Str::password(16, symbols: false);

        try {
            $memberId = DB::transaction(function () use ($dto, $voiceGroup, $password): int {
                $member = $this->users->createActive([
                    'mail'      => $dto->mail,
                    'last_name' => $dto->record->lastName,
                    'password'  => Hash::make($password),
                ]);

                $member->assignRole(RoleName::Member->value);

                // Type de voix facultatif (KAN-116), lu et verrouillé ici : retiré par l'admin depuis la validation, 422. Sans
                // pupitre, pas de type (la validation refuse un type sans pupitre)
                $voiceId = $voiceGroup === null ? null : $this->types->chosen($voiceGroup, $dto->record->voice);

                ($this->saveRecord)($member, $dto->record, $voiceGroup?->id, $voiceId);

                return $member->id;
            });
        } catch (UniqueConstraintViolationException) {
            // Compte créé par quelqu'un d'autre entre la validation et l'écriture
            throw ValidationException::withMessages(['mail' => 'Cette adresse email est déjà utilisée.',]);
        }

        // Envoyé une fois le compte enregistré : un échec en base n'invite personne. Sans adresse, personne à inviter
        if ($dto->mail !== null) {
            Mail::to($dto->mail)->send(new MemberInvitationMail($record->firstName, $dto->mail, $password));
        }

        return $this->users->findRecordById($memberId);
    }
}
