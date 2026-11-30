<?php

use App\Enums\MassRoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Animateurs d'une messe (KAN-26) : le rôle de messe « Animation » du MCD (`mass_roles`), créé une seule fois s'il
    // n'existe pas, et un membre au plus une fois par rôle et par messe (`mass_role_assignments`)
    public function up(): void
    {
        if (!DB::table('mass_roles')->where('name', MassRoleName::Animation->value)->exists()) {
            DB::table('mass_roles')->insert([
                'name'       => MassRoleName::Animation->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Les doublons éventuels (aucun écran ne remplissait la table jusqu'ici) sont réduits à la première affectation
        $keptIds = DB::table('mass_role_assignments')
            ->selectRaw('MIN(id)')
            ->groupBy('mass_id', 'mass_role_id', 'user_id');

        DB::table('mass_role_assignments')->whereNotIn('id', $keptIds)->delete();

        Schema::table('mass_role_assignments', function (Blueprint $table) {
            $table->unique(['mass_id', 'mass_role_id', 'user_id',]);
        });
    }

    // Le rôle « Animation » est gardé : le supprimer emporterait, par cascade, toutes les affectations saisies
    public function down(): void
    {
        Schema::table('mass_role_assignments', function (Blueprint $table) {
            $table->dropUnique(['mass_id', 'mass_role_id', 'user_id',]);
        });
    }
};
