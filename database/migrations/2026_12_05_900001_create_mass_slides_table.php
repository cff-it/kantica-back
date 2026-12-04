<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Diapositives enregistrées d'une messe (KAN-124, décisions du cadrage du lot 9) : générées d'après le programme au premier
// affichage de l'écran des diapositives, puis enregistrées, une ligne par diapositive. Une diapositive générée garde sa source
// dans la messe (élément, strophe et page) et l'empreinte du texte qui l'a produite : elle suit la messe tant qu'elle n'est pas
// retouchée (MassSlideSync). Son contenu est la liste de ses objets, dans l'ordre d'empilement, en pixels d'une diapositive de
// 1280 × 720 et en points pour les tailles de police (SlideTemplate)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mass_slides', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Les diapositives partent avec leur messe
            $table->foreignId('mass_id')->constrained('masses')->cascadeOnDelete();
            // Rang dans le diaporama, de 1 à n
            $table->unsignedInteger('position');
            // MassSlideOrigin : generated (d'après le programme) ou added (à la main)
            $table->string('origin', 20);
            // Source d'une diapositive générée : l'élément de la messe (retiré de la messe : null) et la place du texte dans
            // l'élément (« song:12:1:1 » : strophe 12, 1re fois dans l'ordre de chant, 1re page ; « refrain:1 », « text:1 »)
            $table->foreignId('mass_part_id')->nullable()->constrained('mass_parts')->nullOnDelete();
            $table->string('source_key', 100)->nullable();
            // Empreinte du texte généré (surtitre, lignes, taille) dont la diapositive est partie, ou que la personne a gardée
            $table->string('source_hash', 64)->nullable();
            // Retouchée à la main : jamais changée sans la personne
            $table->boolean('retouched')->default(false);
            // Déplacée à la main : elle reste derrière la diapositive qu'elle suit, au lieu de suivre l'ordre du programme
            $table->boolean('moved')->default(false);
            $table->json('objects');
            $table->timestamps();
            // Une diapositive générée supprimée garde sa ligne : elle ne revient pas seule tant que sa source existe
            $table->softDeletes();

            $table->index(['mass_id', 'position']);
            // Une source n'a qu'une diapositive (supprimée comprise)
            $table->unique(['mass_part_id', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mass_slides');
    }
};
