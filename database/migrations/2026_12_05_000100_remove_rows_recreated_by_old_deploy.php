<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Réparation de la préprod après l'incident du 5 décembre 2026 : un changement de variable sur Railway y a fait construire et
// démarrer le code de `main`, antérieur au lot 7, pendant environ 45 s. Son `app:deploy` a recréé deux choses que le lot 7
// avait retirées :
// - le rôle « secretaire », devenu « bureau » avec KAN-113 (migration `2026_12_04_000001`) ;
// - les voix S1, S2, A1, A2, T1, T2, B1 et B2, retirées par KAN-116 (migration `2026_12_04_000004`) sauf celles qu'une fiche
//   porte.
// Cette migration rejoue ces deux nettoyages, avec les mêmes règles : les comptes du rôle « secretaire » passent à « bureau »,
// puis l'ancien rôle disparaît avec ses permissions ; une de ces voix qu'aucune fiche ne porte est retirée. Elle ne touche
// qu'aux noms que l'ancien code crée : un type de voix ajouté par l'admin depuis KAN-116 reste, quel que soit son nom. Sur une
// base qui n'a pas connu l'incident, elle ne change rien.
return new class extends Migration
{
    // Voix que l'ancienne étape « Groupes de voix et voix » de `app:deploy` crée dans chaque pupitre : S1, S2, A1, A2…
    private const array OLD_DIVISIONS = [1, 2,];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->mergeSecretaryIntoBureau();
            $this->removeUnusedOldVoices();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Rien à rétablir : ces lignes ne devaient plus exister
    public function down(): void {}

    // Même fusion que la migration de KAN-113 : sans rôle « bureau », « secretaire » est renommé ; sinon ses comptes passent à
    // « bureau », sans doublon, puis il disparaît avec ses permissions
    private function mergeSecretaryIntoBureau(): void
    {
        DB::table('roles')->where('name', 'secretaire')->get()->each(function (object $role): void {
            $bureau = DB::table('roles')->where('name', 'bureau')->where('guard_name', $role->guard_name)->first();

            if ($bureau === null) {
                DB::table('roles')->where('id', $role->id)->update(['name' => 'bureau', 'updated_at' => now(),]);

                return;
            }

            DB::table('model_has_roles')->where('role_id', $role->id)->get()->each(
                fn (object $link) => DB::table('model_has_roles')->insertOrIgnore([
                    'role_id'    => $bureau->id,
                    'model_type' => $link->model_type,
                    'model_id'   => $link->model_id,
                ]),
            );
            DB::table('model_has_roles')->where('role_id', $role->id)->delete();
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        });
    }

    private function removeUnusedOldVoices(): void
    {
        foreach (DB::table('voice_groups')->orderBy('id')->get(['id', 'abbreviation',]) as $group) {
            DB::table('voices')
                ->where('vocal_group_id', $group->id)
                ->whereIn('name', array_map(fn (int $division) => $group->abbreviation.$division, self::OLD_DIVISIONS))
                ->whereNotExists(fn ($profiles) => $profiles->selectRaw('1')
                    ->from('user_profiles')
                    ->whereColumn('user_profiles.voice_id', 'voices.id'))
                ->delete();
        }
    }
};
