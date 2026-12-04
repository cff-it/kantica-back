<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// KAN-113 (lot 7) : le rôle « secretaire » devient « bureau », avec les mêmes droits. Le rôle est renommé, pas recréé : les
// comptes qui le portent le gardent. Si un rôle « bureau » existe déjà (synchronisation des rôles lancée avant la migration),
// les comptes de « secretaire » y passent, puis l'ancien rôle disparaît
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('secretaire', 'bureau');
    }

    public function down(): void
    {
        $this->rename('bureau', 'secretaire');
    }

    private function rename(string $from, string $to): void
    {
        DB::table('roles')->where('name', $from)->get()->each(function (object $role) use ($to): void {
            $target = DB::table('roles')->where('name', $to)->where('guard_name', $role->guard_name)->first();

            if ($target === null) {
                DB::table('roles')->where('id', $role->id)->update(['name' => $to, 'updated_at' => now(),]);

                return;
            }

            DB::table('model_has_roles')->where('role_id', $role->id)->get()->each(
                fn (object $link) => DB::table('model_has_roles')->insertOrIgnore([
                    'role_id'    => $target->id,
                    'model_type' => $link->model_type,
                    'model_id'   => $link->model_id,
                ]),
            );
            DB::table('model_has_roles')->where('role_id', $role->id)->delete();
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
