<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Types d'événements (KAN-117, lot 8) : une liste réglée avec le droit « gérer les événements » (nom, couleur, ordre,
// masquage), à la place des quatre valeurs fixes de `events.type`. Un type ne se supprime pas, il se masque. `code` repère
// les types de départ (le classement ne compte que la répétition, KAN-122) ; un type ajouté n'en a pas. Le nom n'a pas
// d'index unique : la liste s'enregistre en entier (deux types peuvent échanger leurs noms), et la règle, sans casse ni
// accents, est celle de la validation.
return new class extends Migration
{
    // Types de départ, dans l'ordre : « Autre » devient « Événement particulier » (cadrage du lot 8)
    private const array TYPES = [
        ['repetition', 'Répétition', '#3a6fc9',],
        ['messe', 'Messe', '#2e7d5b',],
        ['concert', 'Concert', '#8a5a00',],
        ['recollection', 'Récollection', '#6b3fa0',],
        ['autre', 'Événement particulier', '#5f6675',],
    ];

    public function up(): void
    {
        Schema::create('event_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('color', 7);
            $table->string('code', 30)->nullable()->unique();
            $table->unsignedInteger('position');
            $table->boolean('hidden')->default(false);
            $table->timestamps();
        });

        $now = now();

        foreach (self::TYPES as $index => [$code, $name, $color]) {
            DB::table('event_types')->insert([
                'name'       => $name,
                'color'      => $color,
                'code'       => $code,
                'position'   => $index + 1,
                'hidden'     => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_types');
    }
};
