<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// « Projeter » (KAN-112) : une annonce, une prière ou une antienne peut avoir ses diapositives dans le PPTX, au choix ;
// décochée par défaut (décision du cadrage du lot 6)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_parts', function (Blueprint $table) {
            $table->boolean('projected')->default(false)->after('text');
        });
    }

    public function down(): void
    {
        Schema::table('mass_parts', function (Blueprint $table) {
            $table->dropColumn('projected');
        });
    }
};
