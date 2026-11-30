<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    // Couleur d'un thème sans couleur connue (ligne existante hors des thèmes de départ) : l'Ardoise de la charte
    private const string DEFAULT_COLOR = '#5f6675';

    // Thèmes de départ (maquette 03-Repertoire-et-voix/web/01-Repertoire), dans l'ordre de l'année liturgique, avec la
    // couleur relevée sur la maquette. L'admin en ajoute et les modifie ensuite (KAN-23)
    private const array INITIAL_THEMES = [
        'Avent'     => '#6b3fa0',
        'Noël'      => '#c9a227',
        'Pâques'    => '#c9a227',
        'Pentecôte' => '#9e1b1b',
        'Marial'    => '#6a8fd0',
    ];

    // Thèmes liturgiques administrables (KAN-23) : chaque thème a une couleur, choisie librement par l'admin (« #rrggbb »),
    // et un nom unique
    public function up(): void
    {
        Schema::table('song_themes', function (Blueprint $table) {
            $table->string('color', 7)->default(self::DEFAULT_COLOR);
        });

        // Comme pour la référence des cantiques (KAN-13), on ne fusionne pas des thèmes en double : la migration s'arrête
        // et les liste, pour les corriger à la main avant de relancer
        $duplicates = DB::table('song_themes')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('name')
            ->pluck('name');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Thèmes liturgiques en double, à corriger avant de migrer : '.$duplicates->implode(', ').'.',
            );
        }

        Schema::table('song_themes', function (Blueprint $table) {
            $table->unique('name');
        });

        // Les thèmes de départ : créés s'ils manquent, avec leur couleur s'ils existent déjà
        foreach (self::INITIAL_THEMES as $name => $color) {
            if (DB::table('song_themes')->where('name', $name)->exists()) {
                DB::table('song_themes')->where('name', $name)->update(['color' => $color,]);

                continue;
            }

            DB::table('song_themes')->insert([
                'uuid'       => (string) Str::uuid(),
                'name'       => $name,
                'color'      => $color,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    // Les thèmes restent en base : des cantiques peuvent y être rattachés
    public function down(): void
    {
        Schema::table('song_themes', function (Blueprint $table) {
            $table->dropUnique(['name',]);
            $table->dropColumn('color');
        });
    }
};
