<?php

namespace App\Actions\User;

use App\DTOs\User\RoleRightsDTO;
use App\DTOs\User\SetRoleRightsDTO;
use App\Enums\PermissionName;
use App\Repositories\PermissionRepository;
use App\Services\UserRightsService;
use Illuminate\Support\Facades\DB;

// Droits du Bureau ou du Membre (KAN-114), cochés par l'admin : la liste complète remplace l'ancienne, pour tous les comptes
// de ce rôle. Le rôle est verrouillé d'abord : deux changements passent l'un après l'autre
readonly class SetRoleRightsAction
{
    public function __construct(
        private PermissionRepository $permissions,
        private UserRightsService $rights,
    ) {}

    public function __invoke(SetRoleRightsDTO $dto): RoleRightsDTO
    {
        $names = array_map(fn (PermissionName $right) => $right->value, $dto->rights);

        DB::transaction(fn () => $this->permissions->syncRole($this->permissions->findRoleForUpdate($dto->role), $names));

        $this->rights->forget();

        return new RoleRightsDTO($dto->role, PermissionName::inOrder($names), true);
    }
}
