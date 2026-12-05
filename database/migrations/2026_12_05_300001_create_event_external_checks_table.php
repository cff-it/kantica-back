<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Présences des externes à un événement (KAN-121, lot 8) : un invité, un musicien, la famille d'un membre. Elles se saisissent
// avec celles des membres, mais à part : les classements, l'historique de présence et les comptes de présents ne lisent que
// `event_checks`, et ne les comptent donc jamais (décision du cadrage). Une présence par externe et par événement (index
// unique) ; supprimer l'externe ou l'événement les retire.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_external_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('external_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'external_id',]);
            // PostgreSQL ne crée pas d'index pour une clé étrangère : la suppression d'un externe cherche ses présences
            $table->index('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_external_checks');
    }
};
