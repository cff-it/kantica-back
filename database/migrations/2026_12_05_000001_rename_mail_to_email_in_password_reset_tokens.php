<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mot de passe oublié (KAN-85) : le gestionnaire de réinitialisation de Laravel (`DatabaseTokenRepository`) range et cherche
// les jetons par la colonne `email`, nom écrit en dur dans son code. La table avait été créée avec `mail`, comme `users`, et
// n'avait jamais servi : aucune ligne à reprendre. La valeur rangée reste l'adresse du compte (`User::getEmailForPasswordReset`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->renameColumn('mail', 'email');
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->renameColumn('email', 'mail');
        });
    }
};
