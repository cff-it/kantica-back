<?php

namespace App\Actions\User;

use App\Models\User;
use App\Notifications\AccountValidatedNotification;
use App\Repositories\UserRepository;

readonly class ValidateMemberAction
{
    public function __construct(
        private UserRepository $users,
    ) {}

    // Compte désigné par l'UUID de l'adresse, traduit en identifiant par la route (KAN-113) : 404 s'il n'existe pas
    public function __invoke(int $memberId): User
    {
        $member = $this->users->findPlainById($memberId);

        // Mise à jour conditionnelle : un compte déjà actif reste inchangé (idempotent)
        if ($this->users->activate($member)) {
            $member->notify(new AccountValidatedNotification());
        }

        return $member->refresh()->load('roles');
    }
}
