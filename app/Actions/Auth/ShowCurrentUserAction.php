<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\CurrentUserDTO;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\UserRightsService;

// Compte connecté (`GET /api/me`) : rôles, prénoms, fiche, et ses droits (KAN-114), ceux de son rôle et de ses commissions
readonly class ShowCurrentUserAction
{
    public function __construct(
        private UserRepository $users,
        private UserRightsService $rights,
    ) {}

    public function __invoke(User $user): CurrentUserDTO
    {
        return new CurrentUserDTO($this->users->loadCurrentUser($user), $this->rights->of($user));
    }
}
