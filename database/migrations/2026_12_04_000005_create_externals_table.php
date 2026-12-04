<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Externes de la chorale (KAN-115) : famille d'un membre, invités, musiciens. Ni compte, ni mot de passe, ni pupitre (décision du
// cadrage du lot 7) : un nom et un type obligatoires ; prénom, membre de rattachement et téléphone facultatifs. Aucun externe
// n'est créé d'office
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('externals', function (Blueprint $table) {
            $table->id();
            // Mêmes longueurs que le nom et un prénom d'un compte (`users.last_name`, `firstnames.first_name`)
            $table->string('last_name', 100);
            $table->string('first_name', 100)->nullable();
            // ExternalType : family, guest, musician
            $table->string('type', 20);
            // Membre de rattachement (un parent pour la famille) : si son compte est supprimé, l'externe reste, sans rattachement
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            // Même longueur que le téléphone d'une fiche (`user_profiles.phone`)
            $table->string('phone', 30)->nullable();
            $table->timestamps();

            // La fiche d'un membre lit ses externes : PostgreSQL ne crée pas d'index pour une clé étrangère
            $table->index('member_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('externals');
    }
};
