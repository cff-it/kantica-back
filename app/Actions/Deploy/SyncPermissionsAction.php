<?php

namespace App\Actions\Deploy;

use App\Enums\PermissionName;
use App\Repositories\PermissionRepository;
use Illuminate\Support\Facades\DB;

// Droits (KAN-114) : crée les permissions manquantes. Une permission qui vient d'être créée reçoit ses rôles de départ
// (PermissionName::startingRoles), dans la même transaction ; un droit qui existe déjà n'est jamais redonné : l'admin garde la
// main sur le tableau des droits. Idempotent, retourne le nombre de droits créés. Les rôles existent déjà : l'étape « Rôles »
// (SyncRolesAction) passe juste avant, dans `app:deploy` comme dans RoleSeeder. Le cache des permissions de Spatie est vidé
// une dernière fois après les transactions (revue de la PR) : vidé seulement avant leur commit, il pouvait être rempli de
// nouveau par une requête de l'ancien conteneur, sans le dernier droit créé, pour 24 heures
readonly class SyncPermissionsAction
{
    public function __construct(private PermissionRepository $permissions) {}

    public function __invoke(): int
    {
        $created = 0;

        foreach (PermissionName::cases() as $right) {
            $created += (int) DB::transaction(function () use ($right): bool {
                [$permission, $isNew] = $this->permissions->findOrCreate($right);

                if ($isNew) {
                    foreach ($right->startingRoles() as $role) {
                        $this->permissions->giveToRole($role, $permission);
                    }
                }

                return $isNew;
            });
        }

        $this->permissions->forgetCache();

        return $created;
    }
}
