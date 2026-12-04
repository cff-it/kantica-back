<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Commissions de la chorale (KAN-114) : un nom unique, des membres (`commission_user`, un compte dans aucune, une ou plusieurs
// commissions) et des droits, permissions Spatie de la commission (`model_has_permissions`, type `App\Models\Commission`).
// Aucune commission n'est créée d'office (décision du cadrage)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            // Filet de l'unicité du nom, contrôlée sans casse ni accents par CommissionRequest
            $table->string('name', 50)->unique();
            $table->timestamps();
        });

        Schema::create('commission_user', function (Blueprint $table) {
            $table->foreignId('commission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['commission_id', 'user_id',]);
            // Droits d'un compte : ses commissions sont cherchées par compte
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        DB::table('model_has_permissions')->where('model_type', 'App\Models\Commission')->delete();

        Schema::dropIfExists('commission_user');
        Schema::dropIfExists('commissions');
    }
};
