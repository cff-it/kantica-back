<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Cotisations d'un événement (KAN-120, lot 8) : un montant par personne sur l'événement (`events.dues_amount`, en
    // ariary), et les paiements reçus de chaque inscrit (`event_dues_payments` : montant, date, commentaire ; un paiement
    // erroné est annulé, jamais effacé). Remplace l'ancien modèle, jamais branché sur un écran : `need_payment` et
    // `payment_amount` sur l'événement, `has_paid` et `paid_at` sur l'inscription, tables `event_payments` et
    // `user_payments`
    public function up(): void
    {
        // Rien n'écrit dans l'ancien modèle depuis l'application. S'il porte pourtant des données, les reprendre est une
        // décision métier : la migration s'arrête et dit lesquelles, pour les reprendre à la main avant de relancer
        $leftovers = array_filter([
            'event_payments'                        => DB::table('event_payments')->count(),
            'user_payments'                         => DB::table('user_payments')->count(),
            'événements avec need_payment'          => DB::table('events')->where('need_payment', true)->count(),
            'événements avec payment_amount'        => DB::table('events')->whereNotNull('payment_amount')->count(),
            'inscriptions avec has_paid ou paid_at' => DB::table('event_subscriptions')
                ->where(fn ($query) => $query->where('has_paid', true)->orWhereNotNull('paid_at'))
                ->count(),
        ]);

        if ($leftovers !== []) {
            $counts = collect($leftovers)->map(fn (int $count, string $what) => "{$what} : {$count}")->implode(', ');

            throw new RuntimeException(
                "Cotisations (KAN-120) : l'ancien modèle des paiements porte des données, à reprendre avant de migrer ({$counts}).",
            );
        }

        Schema::dropIfExists('user_payments');
        Schema::dropIfExists('event_payments');

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['need_payment', 'payment_amount',]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('dues_amount')->nullable()->after('manager_id');
        });

        Schema::table('event_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['has_paid', 'paid_at',]);
        });

        Schema::create('event_dues_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->date('paid_on');
            $table->string('comment', 500)->nullable();
            // Qui a saisi le paiement, puis qui l'a annulé : le compte peut disparaître, le paiement reste
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'user_id',]);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_dues_payments');

        Schema::table('event_subscriptions', function (Blueprint $table) {
            $table->boolean('has_paid')->default(false)->after('subscribed_at');
            $table->dateTime('paid_at')->nullable()->after('has_paid');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->boolean('need_payment')->default(false);
            $table->integer('payment_amount')->nullable();
        });

        DB::table('events')->whereNotNull('dues_amount')->update([
            'need_payment'   => true,
            'payment_amount' => DB::raw('dues_amount'),
        ]);

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('dues_amount');
        });

        Schema::create('event_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->integer('amount');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('user_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_payment_id')->constrained()->cascadeOnDelete();
            $table->integer('paid_amount')->default(0);
            $table->integer('amount_due');
            $table->text('comment')->nullable();
            $table->boolean('is_cancelled')->default(false);
            $table->boolean('is_done')->default(false);
            $table->timestamps();
        });
    }
};
