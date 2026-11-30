<?php

use App\Enums\MassRoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Animateurs d'une messe (KAN-26) : le rôle de messe « Animation » du MCD (`mass_roles`), créé une seule fois s'il
    // n'existe pas ; un nom de rôle unique (revue de la PR : sans lui, deux saisies simultanées pouvaient recréer deux
    // rôles « Animation ») ; un membre au plus une fois par rôle et par messe (`mass_role_assignments`)
    public function up(): void
    {
        // Comme pour les types de partie (KAN-21) et les thèmes (KAN-23), on ne choisit pas à la place de l'utilisateur :
        // s'il existe déjà des rôles en double, la migration s'arrête et les liste, pour les corriger à la main
        $duplicates = DB::table('mass_roles')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('name')
            ->pluck('name');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Rôles de messe en double, à corriger avant de migrer : '.$duplicates->implode(', ').'.',
            );
        }

        Schema::table('mass_roles', function (Blueprint $table) {
            $table->unique('name');
        });

        if (!DB::table('mass_roles')->where('name', MassRoleName::Animation->value)->exists()) {
            DB::table('mass_roles')->insert([
                'name'       => MassRoleName::Animation->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Des affectations en double (aucun écran ne remplissait la table jusqu'ici) ne sont pas fusionnées : chacune peut
        // porter une note. La migration s'arrête et les liste (revue de la PR), comme pour les rôles
        $duplicateAssignments = DB::table('mass_role_assignments')
            ->select('mass_id', 'mass_role_id', 'user_id')
            ->groupBy('mass_id', 'mass_role_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('mass_id')
            ->orderBy('mass_role_id')
            ->orderBy('user_id')
            ->get();

        if ($duplicateAssignments->isNotEmpty()) {
            throw new RuntimeException(
                'Affectations de rôle de messe en double, à corriger avant de migrer : '
                .$duplicateAssignments
                    ->map(fn ($row) => "messe {$row->mass_id}, rôle {$row->mass_role_id}, membre {$row->user_id}")
                    ->implode(' ; ')
                .'.',
            );
        }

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

        Schema::table('mass_roles', function (Blueprint $table) {
            $table->dropUnique(['name',]);
        });
    }
};
