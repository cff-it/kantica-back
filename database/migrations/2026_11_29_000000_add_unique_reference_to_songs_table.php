<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // La référence d'un cantique est unique dans le répertoire (KAN-13 : « la référence fait foi »). Plusieurs cantiques
    // sans référence restent possibles : NULL n'est jamais en doublon, sous PostgreSQL comme sous SQLite
    public function up(): void
    {
        // Contrairement aux présences (KAN-12), on ne réduit pas les doublons : choisir le cantique à supprimer est une
        // décision métier. La migration s'arrête et les liste, pour les corriger à la main avant de relancer
        $duplicates = DB::table('songs')
            ->select('reference')
            ->whereNotNull('reference')
            ->groupBy('reference')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('reference')
            ->pluck('reference');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Références de cantiques en double, à corriger avant de migrer : '.$duplicates->implode(', ').'.',
            );
        }

        Schema::table('songs', function (Blueprint $table) {
            $table->unique('reference');
        });
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropUnique(['reference',]);
        });
    }
};
