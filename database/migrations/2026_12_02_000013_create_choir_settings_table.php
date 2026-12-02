<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Réglages de la chorale (KAN-106) : une ligne par réglage (`key`), sa valeur en JSON. Un réglage absent prend sa valeur par
// défaut (ChoirSettings) : rien n'est créé ici. Premier réglage : l'heure habituelle des messes (`mass_time`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('choir_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('choir_settings');
    }
};
