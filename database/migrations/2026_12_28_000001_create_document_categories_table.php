<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catégories du menu « Documentation ». Deux au départ : « Vie courante », et « Événementiel », reconnue par son code
 * (`event`) : ses documents peuvent être liés à un événement. Elle se renomme, mais ne se supprime pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('code', 20)->nullable()->unique();
            $table->timestamps();
        });

        foreach ([['name' => 'Vie courante', 'code' => null,], ['name' => 'Événementiel', 'code' => 'event',],] as $category) {
            DB::table('document_categories')->insert([...$category, 'created_at' => now(), 'updated_at' => now(),]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_categories');
    }
};
