<?php

use App\Actions\Song\RefreshSongSearchAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recherche du répertoire en SQL (KAN-101) : texte normalisé de chaque chant (minuscules, sans accents, voir SongSearchText),
// en cinq colonnes : titre, noms usuels, auteur et cote, catégories, livrets et messe chantée, paroles. Rempli ici pour les
// chants existants, puis tenu à jour à chaque enregistrement
return new class() extends Migration
{
    private const array COLUMNS = ['search_title', 'search_aliases', 'search_details', 'search_related', 'search_lyrics',];

    public function up(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->text($column)->default('');
            }
        });

        app(RefreshSongSearchAction::class)();
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
