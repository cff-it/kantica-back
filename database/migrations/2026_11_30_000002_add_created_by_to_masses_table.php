<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Créateur d'une messe (KAN-21) : lui et l'admin peuvent la supprimer (décision du cadrage, 30 novembre 2026). Vide pour
    // les messes créées avant, et quand le compte est supprimé : la messe reste, seul l'admin peut alors la supprimer
    public function up(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('masses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
