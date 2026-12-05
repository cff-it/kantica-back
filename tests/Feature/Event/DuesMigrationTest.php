<?php

namespace Tests\Feature\Event;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Migration des cotisations (KAN-120) : l'ancien modèle des paiements, jamais branché sur un écran (`need_payment` et
 * `payment_amount` sur l'événement, `has_paid` et `paid_at` sur l'inscription, tables `event_payments` et
 * `user_payments`), cède la place à `events.dues_amount` et à `event_dues_payments`. S'il porte des données, la
 * migration s'arrête sans rien changer : les reprendre est une décision métier.
 */
class DuesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'migrations/2026_12_05_950001_replace_event_payments_with_dues.php';

    public function test_the_new_model_replaces_the_old_one(): void
    {
        $this->assertTrue(Schema::hasColumn('events', 'dues_amount'));
        $this->assertTrue(Schema::hasTable('event_dues_payments'));
        $this->assertFalse(Schema::hasColumns('events', ['need_payment',]));
        $this->assertFalse(Schema::hasColumns('events', ['payment_amount',]));
        $this->assertFalse(Schema::hasColumns('event_subscriptions', ['has_paid',]));
        $this->assertFalse(Schema::hasColumns('event_subscriptions', ['paid_at',]));
        $this->assertFalse(Schema::hasTable('event_payments'));
        $this->assertFalse(Schema::hasTable('user_payments'));
    }

    // Retour arrière : l'ancien modèle revient, la cotisation devient `need_payment` et `payment_amount` ; puis la
    // migration rejouée sur un ancien modèle vide reprend ces montants
    public function test_the_migration_can_be_rolled_back_and_replayed(): void
    {
        $migration = require database_path(self::MIGRATION);
        $withDues = Event::factory()->create(['dues_amount' => 10000,]);
        $withoutDues = Event::factory()->create();

        $migration->down();

        $this->assertTrue(Schema::hasTable('event_payments'));
        $this->assertTrue(Schema::hasTable('user_payments'));
        $this->assertFalse(Schema::hasTable('event_dues_payments'));
        $this->assertFalse(Schema::hasColumns('events', ['dues_amount',]));
        $this->assertTrue((bool) DB::table('events')->where('id', $withDues->id)->value('need_payment'));
        $this->assertSame(10000, (int) DB::table('events')->where('id', $withDues->id)->value('payment_amount'));
        $this->assertFalse((bool) DB::table('events')->where('id', $withoutDues->id)->value('need_payment'));

        // Un montant repris dans l'ancien modèle est une donnée : la migration s'arrête
        $this->assertStopsWith($migration, 'événements avec need_payment : 1, événements avec payment_amount : 1');

        DB::table('events')->update(['need_payment' => false, 'payment_amount' => null,]);
        $migration->up();

        $this->assertTrue(Schema::hasTable('event_dues_payments'));
        $this->assertFalse(Schema::hasTable('event_payments'));
        $this->assertNull(DB::table('events')->where('id', $withDues->id)->value('dues_amount'));
    }

    // Chaque sorte de donnée de l'ancien modèle arrête la migration, qui la compte et ne change rien
    public function test_the_migration_stops_on_data_of_the_old_model(): void
    {
        $migration = require database_path(self::MIGRATION);
        $event = Event::factory()->create();
        $user = User::factory()->create();
        $migration->down();
        $now = now();
        $paymentId = DB::table('event_payments')->insertGetId([
            'event_id'   => $event->id,
            'name'       => 'Cotisation',
            'amount'     => 10000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('user_payments')->insert([
            'uuid'             => (string) Str::uuid(),
            'user_id'          => $user->id,
            'event_payment_id' => $paymentId,
            'amount_due'       => 10000,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);
        DB::table('event_subscriptions')->insert([
            'event_id'      => $event->id,
            'user_id'       => $user->id,
            'subscribed_at' => $now,
            'has_paid'      => true,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $this->assertStopsWith(
            $migration,
            'event_payments : 1, user_payments : 1, inscriptions avec has_paid ou paid_at : 1',
        );

        $this->assertTrue(Schema::hasTable('event_payments'));
        $this->assertTrue(Schema::hasColumns('event_subscriptions', ['has_paid', 'paid_at',]));
        $this->assertFalse(Schema::hasTable('event_dues_payments'));
        $this->assertSame(1, DB::table('user_payments')->count());
    }

    private function assertStopsWith(object $migration, string $counts): void
    {
        try {
            $migration->up();
            $this->fail('La migration devait s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                "Cotisations (KAN-120) : l'ancien modèle des paiements porte des données, à reprendre avant de migrer ({$counts}).",
                $exception->getMessage(),
            );
        }
    }
}
