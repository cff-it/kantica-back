<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Un seul cantique par partie de messe (KAN-7, décision du cadrage) : « Changer » le remplace. Comme pour la référence
    // des cantiques (KAN-13), on ne choisit pas à la place de l'utilisateur : s'il existe déjà des parties avec plusieurs
    // cantiques, la migration s'arrête et les liste, pour les corriger à la main avant de relancer
    public function up(): void
    {
        $duplicates = DB::table('mass_songs')
            ->select('mass_part_id')
            ->groupBy('mass_part_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('mass_part_id')
            ->pluck('mass_part_id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Parties de messe avec plusieurs cantiques, à corriger avant de migrer : '.$duplicates->implode(', ').'.',
            );
        }

        Schema::table('mass_songs', function (Blueprint $table) {
            $table->unique('mass_part_id');
        });
    }

    public function down(): void
    {
        Schema::table('mass_songs', function (Blueprint $table) {
            $table->dropUnique(['mass_part_id',]);
        });
    }
};
