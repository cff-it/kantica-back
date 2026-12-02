<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recherche du répertoire en SQL (KAN-101) : texte normalisé de chaque chant (minuscules, sans accents, voir SongSearchText),
// en cinq colonnes : titre, noms usuels, auteur et cote, catégories, livrets et messe chantée, paroles. La migration ne fait
// que les créer, sans dépendre du code de l'application (revue de la PR) : `app:deploy` les remplit ensuite à chaque
// déploiement (étape « Texte de recherche des chants »), `php artisan app:refresh-song-search` en local ; l'application les
// tient à jour à chaque enregistrement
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
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
