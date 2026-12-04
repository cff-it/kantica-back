<?php

namespace App\Actions\Member;

use App\DTOs\Member\MemberProfileDTO;
use App\Models\User;
use App\Models\VoiceGroup;
use App\Repositories\MemberProfileRepository;
use App\Repositories\VoiceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class UpdateOwnProfileAction
{
    public function __construct(
        private MemberProfileRepository $profiles,
        private VoiceRepository $voices,
    ) {}

    // Crée la fiche si elle n'existe pas, sinon la met à jour (upsert sur l'utilisateur courant). Le type de voix n'est jamais
    // saisi ici (KAN-116) : il reste tant que le pupitre ne change pas, et part avec l'ancien pupitre
    public function __invoke(User $user, MemberProfileDTO $dto): User
    {
        $attributes = ['phone' => $dto->phone,];

        if ($dto->voiceGroup !== null) {
            $voiceGroup = $this->voices->findGroupByAbbreviation($dto->voiceGroup);

            // Pupitre modifiable : on l'enregistre. Sinon il doit être celui de la fiche (voir UserPolicy)
            if ($user->can('updateOwnVoice', User::class)) {
                $attributes['voice_group_id'] = $voiceGroup->id;
            } else {
                $this->ensureVoiceGroupIsUnchanged($user, $voiceGroup);
            }

            // Le type de voix n'appartient qu'à l'ancien pupitre
            if ($user->profile !== null && $user->profile->voice_group_id !== $voiceGroup->id) {
                $attributes['voice_id'] = null;
            }
        }

        DB::transaction(function () use ($user, $dto, $attributes): void {
            $this->profiles->updateLastName($user, $dto->lastName);
            $this->profiles->replaceFirstnames($user, $this->splitFirstName($dto->firstName));
            $this->profiles->upsertProfile($user, $attributes);
        });

        return $this->profiles->load($user);
    }

    /**
     * Chaque mot du prénom saisi est un prénom à part entière ("Hanta Rasoa" donne deux lignes).
     * Les espaces en trop ne créent pas de prénom vide.
     *
     * @return list<string>
     */
    private function splitFirstName(string $firstName): array
    {
        return array_values(array_filter(explode(' ', $firstName), fn (string $word) => $word !== ''));
    }

    // Renvoyer le pupitre déjà enregistré reste permis (le formulaire est pré-rempli avec la fiche)
    private function ensureVoiceGroupIsUnchanged(User $user, VoiceGroup $voiceGroup): void
    {
        if ($user->profile->voice_group_id === $voiceGroup->id) {
            return;
        }

        throw ValidationException::withMessages([
            'voice_group' => 'Votre pupitre ne peut être modifié que par le bureau ou un administrateur.',
        ]);
    }
}
