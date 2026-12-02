<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

    // Retour à l'ancien type : seules les strophes « autre » libellées « Pont » (sans tenir compte de la casse ni des
    // accents) redeviennent des ponts. Une autre (« Coda », « Antienne ») n'a pas d'équivalent : la changer en pont
    // perdrait son libellé sans retour, et une strophe « autre » laissée telle quelle ferait échouer l'ancien code (type
    // inconnu de son énumération). Comme les autres migrations, on s'arrête avant tout changement et on les liste, pour les
    // corriger à la main (revue de la PR)
    public function down(): void
    {
        $others = DB::table('song_sections')
            ->join('songs', 'songs.id', '=', 'song_sections.song_id')
            ->where('song_sections.type', 'autre')
            ->orderBy('songs.id')
            ->orderBy('song_sections.position')
            ->get(['songs.title', 'song_sections.label',]);

        $blocking = $others->reject(fn (object $row) => Str::ascii(Str::lower(trim($row->label ?? ''))) === 'pont');

        if ($blocking->isNotEmpty()) {
            throw new RuntimeException(
                'Strophes « autre » sans équivalent dans l\'ancien type, à corriger avant le retour en arrière : '
                .$blocking->map(fn (object $row) => '« '.($row->label ?? 'Autre').' » ('.$row->title.')')->unique()->implode(', ').'.',
            );
        }

        DB::table('song_sections')->where('type', 'autre')->update(['type' => 'pont',]);

        Schema::table('song_sections', function (Blueprint $table) {
            $table->dropColumn('label');
        });
    }
};
