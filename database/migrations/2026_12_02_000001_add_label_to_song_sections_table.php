<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Strophes (KAN-97) : un troisième type « autre », avec un libellé saisi à la main (50 caractères, obligatoire pour ce
// type seulement). L'ancien type « pont » devient un « autre » libellé « Pont » : aucun texte n'est perdu
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('song_sections', function (Blueprint $table) {
            $table->string('label', 50)->nullable();
        });

        DB::table('song_sections')->where('type', 'pont')->update(['type' => 'autre', 'label' => 'Pont',]);
    }

    // Retour à l'ancien type : une strophe « autre » redevient un pont (son libellé est perdu)
    public function down(): void
    {
        DB::table('song_sections')->where('type', 'autre')->update(['type' => 'pont',]);

        Schema::table('song_sections', function (Blueprint $table) {
            $table->dropColumn('label');
        });
    }
};
