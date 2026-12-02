<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Index de `mass_songs.song_id` (KAN-103) : la liste du répertoire y cherche, pour chaque ligne, la dernière messe où le chant
// a été chanté (`last_sung_at`), et la fiche son historique. PostgreSQL ne crée pas d'index pour une clé étrangère (revue de
// la PR)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_songs', function (Blueprint $table) {
            $table->index('song_id');
        });
    }

    public function down(): void
    {
        Schema::table('mass_songs', function (Blueprint $table) {
            $table->dropIndex(['song_id',]);
        });
    }
};
