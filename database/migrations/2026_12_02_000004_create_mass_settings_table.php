<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Messes chantées (KAN-99, lot 5) : un groupe de chants composés ensemble (Kyrie, Gloria, Sanctus, Agnus de la « Messe de
// saint Boniface »), un nom unique et un compositeur facultatif. Un chant appartient à une seule messe chantée (décision du
// cadrage) ; supprimer la messe chantée laisse ses chants sans groupe (`nullOnDelete`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mass_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100)->unique();
            $table->string('composer', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('songs', function (Blueprint $table) {
            $table->foreignId('mass_setting_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mass_setting_id');
        });

        Schema::dropIfExists('mass_settings');
    }
};
