<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Connexion par Google et par Facebook (KAN-2) : les comptes Google ou Facebook liés à un compte Kantica. Un compte du
// fournisseur est désigné par son identifiant chez lui (`sub` de Google, identifiant propre à l'application chez Facebook :
// une longue chaîne), jamais par son adresse. Il n'est lié qu'à un seul compte Kantica, et un compte Kantica n'en a qu'un
// par fournisseur : les deux index uniques. Adresse et nom ne servent qu'à l'affichage (« Comptes liés ») ; aucun jeton du
// fournisseur n'est gardé
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_user_id', 255);
            $table->string('email', 255)->nullable();
            $table->string('name', 255)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id',]);
            $table->unique(['user_id', 'provider',]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_social_accounts');
    }
};
