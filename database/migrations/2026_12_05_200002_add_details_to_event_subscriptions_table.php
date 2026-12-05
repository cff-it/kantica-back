<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Inscriptions à un événement (KAN-119, lot 8). Une inscription (une par membre et par événement, index existant) porte :
// - `reason` et `message` : motif (`invitation`, `possible_absence`, `other`) et message, facultatifs ;
// - `cancelled_at` et `cancellation_message` : « Annuler mon inscription », immédiat, avec un message obligatoire. La ligne
//   reste : le responsable lit les annulations, et le membre peut se réinscrire tant que les inscriptions sont ouvertes.
// Ses invités sont des externes (`event_subscription_guests`) ; `event_id` y redit l'événement de l'inscription, pour qu'un
// externe ne soit invité qu'une fois par événement (index unique). Une inscription annulée perd ses invités.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_subscriptions', function (Blueprint $table) {
            $table->string('reason', 20)->nullable();
            $table->text('message')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancellation_message')->nullable();
        });

        Schema::create('event_subscription_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('external_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'external_id',]);
            // PostgreSQL ne crée pas d'index pour une clé étrangère : les invités se lisent par inscription
            $table->index('event_subscription_id');
            $table->index('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_subscription_guests');

        Schema::table('event_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['reason', 'message', 'cancelled_at', 'cancellation_message',]);
        });
    }
};
