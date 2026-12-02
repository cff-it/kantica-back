<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Livrets (KAN-96, lot 5) : la page d'un chant dans chaque livret. Un livret a un nom unique et une couleur, celle de sa
// couverture (décision du cadrage : une seule, au lieu des deux colonnes du MCD). Un chant a au plus une page par livret, de
// 1 à 9999, et plusieurs chants peuvent partager une page. La page remplace `position`, qui ne servait pas
return new class extends Migration
{
    // Bleu CFF pour un livret déjà présent sans couleur lisible, que l'admin change ensuite
    private const string DEFAULT_COLOR = '#3a6fc9';

    public function up(): void
    {
        // Aucune route n'écrivait ces tables avant ce ticket. Une ligne de `song_libretti` posée à la main n'aurait pas de
        // page, et deux livrets de même nom empêcheraient l'index unique : comme les autres migrations, on s'arrête avant
        // tout changement et on les liste, pour les corriger à la main
        $this->stopOnSongsWithoutPage();
        $this->stopOnDuplicateNames();

        Schema::table('libretti', function (Blueprint $table) {
            $table->string('color', 7)->default(self::DEFAULT_COLOR);
        });

        // La première couleur du MCD devient la couleur du livret quand elle est au format #rrggbb
        DB::table('libretti')
            ->whereNotNull('color_one')
            ->get(['id', 'color_one',])
            ->filter(fn (object $row) => preg_match('/^#[0-9a-fA-F]{6}$/', $row->color_one) === 1)
            ->each(fn (object $row) => DB::table('libretti')->where('id', $row->id)->update([
                'color' => strtolower($row->color_one),
            ]));

        Schema::table('libretti', function (Blueprint $table) {
            $table->dropColumn(['color_one', 'color_two',]);
        });

        Schema::table('libretti', function (Blueprint $table) {
            $table->unique('name');
        });

        // La table est vide (contrôlé plus haut) : elle est recréée avec la page, plutôt que de lui ajouter une colonne
        // obligatoire sans valeur par défaut, ce que SQLite refuse
        Schema::drop('song_libretti');
        Schema::create('song_libretti', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->foreignId('libretto_id')->constrained('libretti')->cascadeOnDelete();
            $table->unsignedSmallInteger('page');
            $table->timestamps();

            // Un chant une fois par livret ; la liste d'un livret se lit dans l'ordre des pages
            $table->unique(['song_id', 'libretto_id',]);
            $table->index(['libretto_id', 'page',]);
        });
    }

    // Retour aux deux couleurs et à la position : les pages saisies seraient perdues. On s'arrête s'il en existe, pour les
    // retirer à la main
    public function down(): void
    {
        if (DB::table('song_libretti')->exists()) {
            throw new RuntimeException('Des chants ont une page dans un livret : le retour en arrière les perdrait. Retirez-les d\'abord.');
        }

        Schema::drop('song_libretti');
        Schema::create('song_libretti', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->foreignId('libretto_id')->constrained('libretti')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('libretti', function (Blueprint $table) {
            $table->dropUnique(['name',]);
        });

        Schema::table('libretti', function (Blueprint $table) {
            $table->string('color_one', 50)->nullable();
            $table->string('color_two', 50)->nullable();
        });

        DB::table('libretti')->update(['color_one' => DB::raw('color'),]);

        Schema::table('libretti', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }

    private function stopOnSongsWithoutPage(): void
    {
        $links = DB::table('song_libretti')
            ->join('songs', 'songs.id', '=', 'song_libretti.song_id')
            ->join('libretti', 'libretti.id', '=', 'song_libretti.libretto_id')
            ->orderBy('songs.title')
            ->get(['songs.title', 'libretti.name',]);

        if ($links->isNotEmpty()) {
            throw new RuntimeException(
                'Chants rangés dans un livret sans page, à retirer avant la migration : '
                .$links->map(fn (object $link) => '« '.$link->title.' » ('.$link->name.')')->implode(', ').'.',
            );
        }
    }

    private function stopOnDuplicateNames(): void
    {
        $duplicates = DB::table('libretti')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('name')
            ->pluck('name');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Livrets de même nom, à corriger avant la migration : '.$duplicates->implode(', ').'.');
        }
    }
};
