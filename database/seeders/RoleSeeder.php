<?php

namespace Database\Seeders;

use App\Actions\Deploy\SyncPermissionsAction;
use App\Actions\Deploy\SyncRolesAction;
use Illuminate\Database\Seeder;

// Rôles, puis droits avec leurs rôles de départ (KAN-114), comme les deux premières étapes de `app:deploy`
class RoleSeeder extends Seeder
{
    public function run(SyncRolesAction $syncRoles, SyncPermissionsAction $syncPermissions): void
    {
        $syncRoles();
        $syncPermissions();
    }
}
