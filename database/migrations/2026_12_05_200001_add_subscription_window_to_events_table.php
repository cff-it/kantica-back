<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Inscriptions à un événement (KAN-119, lot 8) : l'événement dit s'il les accepte (`subscriptions_enabled`) et quand
// (« fermé, actif, en prévision » du besoin) :
// - `subscriptions_open_at` : ouverture ; vide, dès que l'événement les accepte ;
// - `subscriptions_close_at` : clôture ; vide, au début de l'événement.
// Les événements existants n'en acceptent pas, sauf ceux qui ont déjà des inscrits (ancienne route `subscribe`, sans écran) :
// leurs inscriptions restent comptées et lisibles.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('subscriptions_enabled')->default(false);
            $table->dateTime('subscriptions_open_at')->nullable();
            $table->dateTime('subscriptions_close_at')->nullable();
        });

        DB::table('events')
            ->whereExists(fn (Builder $subscriptions) => $subscriptions
                ->select(DB::raw(1))
                ->from('event_subscriptions')
                ->whereColumn('event_subscriptions.event_id', 'events.id'))
            ->update(['subscriptions_enabled' => true,]);
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['subscriptions_enabled', 'subscriptions_open_at', 'subscriptions_close_at',]);
        });
    }
};
