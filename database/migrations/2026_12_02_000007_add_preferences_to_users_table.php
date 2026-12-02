<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Préférences d'un compte (KAN-103) : informations de la liste du répertoire, thème, taille du texte des paroles. NULL tant
// que rien n'est enregistré : les valeurs par défaut s'appliquent (UserPreferences)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('preferences');
        });
    }
};
