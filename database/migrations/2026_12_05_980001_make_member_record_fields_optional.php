<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Ajout d'un membre avec son nom et son prénom seulement (correction hors ticket, 5 décembre 2026) : le reste de la fiche
// devient facultatif. Trois colonnes obligatoires le deviennent aussi : l'email du compte (un membre ajouté sans adresse
// n'a ni connexion ni invitation ; l'index unique reste, PostgreSQL et SQLite y acceptent plusieurs NULL), le pupitre de la
// fiche et le nom de la personne à contacter en cas d'urgence. Les autres colonnes de la fiche l'étaient déjà
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mail')->nullable()->change();
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->foreignId('voice_group_id')->nullable()->change();
        });

        Schema::table('user_emergency_contacts', function (Blueprint $table) {
            $table->string('contact_name', 255)->nullable()->change();
        });
    }

    // Les trois colonnes redeviennent obligatoires. Comptes sans email, fiches sans pupitre ou contacts d'urgence sans nom :
    // comme les autres migrations, on s'arrête avant tout changement et on les liste, pour les compléter à la main
    public function down(): void
    {
        $blocking = array_filter([
            'comptes sans adresse email' => $this->names(DB::table('users')->whereNull('users.mail')),
            'fiches sans pupitre'        => $this->names(
                DB::table('user_profiles')
                    ->join('users', 'users.id', '=', 'user_profiles.user_id')
                    ->whereNull('user_profiles.voice_group_id'),
            ),
            'contacts d\'urgence sans nom' => $this->names(
                DB::table('user_emergency_contacts')
                    ->join('users', 'users.id', '=', 'user_emergency_contacts.user_id')
                    ->whereNull('user_emergency_contacts.contact_name'),
            ),
        ]);

        if ($blocking !== []) {
            throw new RuntimeException(
                'Fiches à compléter avant le retour en arrière : '
                .collect($blocking)->map(fn (string $names, string $label) => $label.' ('.$names.')')->implode(' ; ').'.',
            );
        }

        Schema::table('user_emergency_contacts', function (Blueprint $table) {
            $table->string('contact_name', 255)->nullable(false)->change();
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->foreignId('voice_group_id')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('mail')->nullable(false)->change();
        });
    }

    // « Rakoto n° 12, Rabe n° 14 » : les comptes concernés, par identifiant ; chaîne vide sans compte
    private function names(Builder $query): string
    {
        return $query->orderBy('users.id')
            ->get(['users.id', 'users.last_name',])
            ->map(fn (object $user) => trim(($user->last_name ?? '').' n° '.$user->id))
            ->unique()
            ->implode(', ');
    }
};
