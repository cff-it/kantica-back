<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Noms usuels d'un chant (KAN-98, lot 5) : « Minuit, chrétiens » pour le « Cantique de Noël », 10 au plus. Liste JSON, vide
// par défaut : les chants déjà enregistrés en reçoivent une vide
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->json('aliases')->nullable();
        });

        DB::table('songs')->update(['aliases' => '[]',]);
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropColumn('aliases');
        });
    }
};
