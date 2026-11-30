<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ordre des sections d'un cantique de messe (KAN-17) : chaque élément est coché (chanté) ou non, comme les cases de la
    // maquette de composition. Les éléments déjà en base restent chantés
    public function up(): void
    {
        Schema::table('mass_song_sections', function (Blueprint $table) {
            $table->boolean('selected')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('mass_song_sections', function (Blueprint $table) {
            $table->dropColumn('selected');
        });
    }
};
