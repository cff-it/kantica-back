<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Programme public d'une messe (KAN-11) : jeton du lien de partage (32 caractères aléatoires, unique, hors MCD : validé
    // par l'utilisateur au cadrage du 30 novembre 2026). `is_public` (MCD) devient l'indicateur du partage, faux par défaut :
    // aucune messe n'avait encore de lien (la colonne valait vrai par défaut sans que rien ne la lise), toutes redeviennent
    // privées
    public function up(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->string('share_token', 32)->nullable()->unique();
            $table->boolean('is_public')->default(false)->change();
        });

        DB::table('masses')->update(['is_public' => false,]);
    }

    public function down(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->dropUnique(['share_token',]);
            $table->dropColumn('share_token');
            $table->boolean('is_public')->default(true)->change();
        });
    }
};
