<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\CurrentUserDTO;
use App\Models\User;
use App\Repositories\MemberRepository;
use App\Repositories\UserRepository;
use App\Services\UserRightsService;

// Compte connecté (`GET /api/me`) : rôles, prénoms, fiche, et ses droits (KAN-114), ceux de son rôle et de ses commissions ;
// s'il est choriste (KAN-117 : le formulaire d'un événement ne propose le créateur en responsable que dans ce cas)
readonly class ShowCurrentUserAction
{
    public function __construct(
        private UserRepository $users,
        private UserRightsService $rights,
        private MemberRepository $members,
    ) {}

    public function __invoke(User $user): CurrentUserDTO
    {
        return new CurrentUserDTO(
            $this->users->loadCurrentUser($user),
            $this->rights->of($user),
            $this->members->isAttendee($user->id),
        );
    }
}
