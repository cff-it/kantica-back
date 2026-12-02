<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Vidéo et partitions d'un chant (KAN-100, lot 5). Les liens (`song_links`, MCD) ont un type déduit de l'adresse (décision
// du cadrage) : « YouTube » ou « Autre », les deux lignes de `link_types` créées ici si elles manquent. Les partitions
// (`song_scores`) sont des fichiers PDF, JPEG ou PNG de 10 Mo au plus, rangés sur le disque des partitions ; une partition
// masquée (`is_masked`) n'est montrée qu'à l'admin
return new class extends Migration
{
    private const array LINK_TYPES = ['YouTube', 'Autre',];

    public function up(): void
    {
        // Le nom d'un type de lien devient unique (revue de la PR) : comme les autres migrations, on s'arrête avant tout
        // changement s'il existe déjà des doublons, en les listant
        $duplicates = DB::table('link_types')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')->orderBy('name')->pluck('name');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Types de liens de même nom, à corriger avant la migration : '.$duplicates->implode(', ').'.');
        }

        Schema::table('link_types', function (Blueprint $table) {
            $table->unique('name');
        });

        foreach (self::LINK_TYPES as $name) {
            if (!DB::table('link_types')->where('name', $name)->exists()) {
                DB::table('link_types')->insert([
                    'uuid'       => (string) Str::uuid(),
                    'name'       => $name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::create('song_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('path', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->boolean('is_masked')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    // Les fichiers restent sur le disque : seules les lignes partent (à nettoyer à la main si besoin). Les types de liens
    // restent aussi : des liens peuvent y renvoyer
    public function down(): void
    {
        Schema::dropIfExists('song_scores');

        Schema::table('link_types', function (Blueprint $table) {
            $table->dropUnique(['name',]);
        });
    }
};
