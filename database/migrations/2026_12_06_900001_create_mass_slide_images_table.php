<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Images des diapositives d'une messe (KAN-127, lot 9) : une ligne par image envoyée, rangée à part des diapositives (décision
 * du cadrage) : un objet image d'une diapositive cite son UUID. Les lignes partent avec leur messe (cascade) ; leurs fichiers
 * sont retirés du disque par l'action qui supprime la messe, et ceux qu'aucune diapositive ne cite à l'ouverture de l'écran
 * (MassSlideImageService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mass_slide_images', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Index posé à la main : PostgreSQL n'en crée pas pour une clé étrangère
            $table->foreignId('mass_id')->index()->constrained('masses')->cascadeOnDelete();
            $table->string('path');
            $table->string('mime', 50);
            // Taille affichée, en pixels : celle du fichier, largeur et hauteur échangées par un quart de tour (orientation 5 à 8)
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            // Orientation EXIF d'un JPEG (1 à 8), 1 pour un PNG ou un JPEG qui n'en porte pas
            $table->unsignedTinyInteger('orientation')->default(1);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mass_slide_images');
    }
};
