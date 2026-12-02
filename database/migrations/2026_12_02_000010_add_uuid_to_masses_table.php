<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Adresses des messes (KAN-105) : une messe est désignée par un UUID, dans les adresses du front et de l'API, à la place de
// son numéro (qui se devine en comptant). Les messes existantes en reçoivent un ; les nouvelles le reçoivent du modèle
// (HasUuids). `id` reste la clé interne
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
        });

        DB::table('masses')
            ->whereNull('uuid')
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $id) => DB::table('masses')->where('id', $id)->update(['uuid' => (string) Str::uuid(),]));

        Schema::table('masses', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->change();
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
