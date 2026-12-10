<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Connexion par Google et par Facebook (KAN-2) : un compte créé par l'un d'eux n'a pas de mot de passe (il peut en choisir
// un par « Mot de passe oublié »), `users.password` devient donc facultatif. `users.facebook_id`, petit entier du MCD jamais
// lu ni écrit (l'identifiant d'un compte Facebook est une longue chaîne, qui n'y tiendrait pas), est retirée : les comptes
// liés sont dans `user_social_accounts`
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('facebook_id');
        });
    }

    // Le mot de passe redevient obligatoire, `facebook_id` revient vide. Comptes sans mot de passe : comme les autres
    // migrations, on s'arrête avant tout changement et on les liste, pour qu'ils en choisissent un (« Mot de passe oublié »)
    public function down(): void
    {
        $withoutPassword = DB::table('users')
            ->whereNull('password')
            ->orderBy('id')
            ->get(['id', 'last_name',])
            ->map(fn (object $user) => trim(($user->last_name ?? '').' n° '.$user->id))
            ->implode(', ');

        if ($withoutPassword !== '') {
            throw new RuntimeException('Comptes sans mot de passe, à compléter avant le retour en arrière : '.$withoutPassword.'.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->smallInteger('facebook_id')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
        });
    }
};
