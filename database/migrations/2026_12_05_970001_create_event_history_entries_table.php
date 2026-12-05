<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Historique des modifications d'un événement (KAN-123, lot 8) : une ligne par changement d'une inscription, d'un paiement
    // de cotisation ou des présences, écrite par l'application au moment du changement et jamais modifiée ensuite. Qui
    // (`author_id`, et son nom tel qu'il était, `author_name`), quand (`created_at`), quoi (`type`, la personne concernée
    // `subject_name`, et les valeurs avant et après dans `lines`). Les noms sont figés : un compte renommé ou supprimé depuis ne
    // change pas ce qui a été écrit
    public function up(): void
    {
        Schema::create('event_history_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            // L'auteur peut disparaître, la ligne reste avec son nom
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->string('subject_name')->nullable();
            // Liste de `{label, old, new}` : textes prêts à afficher, `old` à null pour une valeur qui n'existait pas avant
            $table->json('lines');
            $table->dateTime('created_at');

            $table->index(['event_id', 'created_at', 'id',]);
            $table->index('author_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_history_entries');
    }
};
