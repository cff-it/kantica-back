<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Models\Event;
use App\Models\EventType;
use Database\Factories\EventFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration des événements vers les types et les lieux en table (KAN-117) : chaque événement reçoit un UUID, son type devient
 * une référence (un type inconnu devient « Événement particulier »), son lieu saisi une entrée de la liste des lieux.
 */
class EventReferencesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'migrations/2026_12_05_100003_turn_event_type_and_location_into_references.php';

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    protected function setUp(): void
    {
        parent::setUp();

        // État d'avant KAN-117 : `type` et `location` en texte
        $this->migration()->down();
    }

    public function test_the_rollback_state_is_the_one_before_kan_117(): void
    {
        $this->assertTrue(Schema::hasColumns('events', ['type', 'location',]));
        $this->assertFalse(Schema::hasColumn('events', 'uuid'));
        $this->assertFalse(Schema::hasColumn('events', 'event_type_id'));
        $this->assertFalse(Schema::hasColumn('events', 'place_id'));
        $this->assertFalse(Schema::hasColumn('events', 'manager_id'));
        $this->assertFalse(Schema::hasColumn('events', 'cancelled_at'));
    }

    public function test_existing_events_get_a_uuid_a_type_and_a_place(): void
    {
        $longName = str_repeat('Salle ', 20).'du fond';
        $events = [
            'repetition' => $this->oldEvent('repetition', '  Salle paroissiale  '),
            'messe'      => $this->oldEvent('messe', 'Salle paroissiale'),
            'concert'    => $this->oldEvent('concert', 'salle PAROISSIALE'),
            'recollection' => $this->oldEvent('recollection', 'Cathédrale d\'Andohalo'),
            'autre'      => $this->oldEvent('autre', 'Cathedrale d\'andohalo'),
            'inconnu'    => $this->oldEvent('sortie', ''),
            'sans lieu'  => $this->oldEvent('repetition', null),
            'long'       => $this->oldEvent('repetition', $longName),
        ];

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('events', 'type'));
        $this->assertFalse(Schema::hasColumn('events', 'location'));
        $rows = DB::table('events')->get()->keyBy('id');

        foreach ($events as $id) {
            $this->assertMatchesRegularExpression(self::UUID, $rows[$id]->uuid);
            $this->assertNull($rows[$id]->manager_id);
            $this->assertNull($rows[$id]->cancelled_at);
        }

        $this->assertSame(8, $rows->pluck('uuid')->unique()->count());
        $this->assertSame(EventFactory::typeId(EventTypeCode::Repetition), (int) $rows[$events['repetition']]->event_type_id);
        $this->assertSame(EventFactory::typeId(EventTypeCode::Mass), (int) $rows[$events['messe']]->event_type_id);
        $this->assertSame(EventFactory::typeId(EventTypeCode::Concert), (int) $rows[$events['concert']]->event_type_id);
        $this->assertSame(EventFactory::typeId(EventTypeCode::Recollection), (int) $rows[$events['recollection']]->event_type_id);
        $this->assertSame(EventFactory::typeId(EventTypeCode::Other), (int) $rows[$events['autre']]->event_type_id);
        // Un type que la liste ne connaît pas devient « Événement particulier »
        $this->assertSame(EventFactory::typeId(EventTypeCode::Other), (int) $rows[$events['inconnu']]->event_type_id);

        // Espaces retirés autour ; un lieu saisi sous plusieurs formes n'en fait qu'un, sous la première rencontrée
        $places = DB::table('places')->orderBy('id')->pluck('name', 'id');
        $this->assertSame(['Salle paroissiale', 'Cathédrale d\'Andohalo', mb_substr($longName, 0, 100),], $places->values()->all());
        $salle = $places->search('Salle paroissiale');
        $cathedrale = $places->search('Cathédrale d\'Andohalo');
        $this->assertSame([$salle, $salle, $salle,], [
            (int) $rows[$events['repetition']]->place_id,
            (int) $rows[$events['messe']]->place_id,
            (int) $rows[$events['concert']]->place_id,
        ]);
        $this->assertSame([$cathedrale, $cathedrale,], [
            (int) $rows[$events['recollection']]->place_id,
            (int) $rows[$events['autre']]->place_id,
        ]);
        // Lieu vide ou absent : sans lieu ; lieu trop long : coupé à 100 caractères
        $this->assertNull($rows[$events['inconnu']]->place_id);
        $this->assertNull($rows[$events['sans lieu']]->place_id);
        $this->assertSame(100, mb_strlen($places[(int) $rows[$events['long']]->place_id]));
    }

    // Un lieu déjà dans la liste (la migration rejouée après son retour arrière) est repris, sans doublon
    public function test_a_place_already_listed_is_reused(): void
    {
        $now = now();
        $listed = DB::table('places')->insertGetId(['name' => 'Salle paroissiale', 'created_at' => $now, 'updated_at' => $now,]);
        $event = $this->oldEvent('repetition', 'SALLE PAROISSIALE');

        $this->migration()->up();

        $this->assertSame(1, DB::table('places')->count());
        $this->assertSame($listed, (int) DB::table('events')->where('id', $event)->value('place_id'));
    }

    // Retour arrière : le type redevient un texte, le lieu son nom ; les lieux restent dans la liste, et la migration rejouée
    // rattache chaque événement au même lieu. Seules les quatre valeurs de l'ancien enum `EventType` sont reprises : une
    // Récollection ou un type ajouté redeviennent « autre » (revue de la PR : sinon, le code d'avant finirait en erreur 500)
    public function test_the_migration_can_be_rolled_back_and_replayed(): void
    {
        $this->migration()->up();
        $outing = EventType::create(['name' => 'Sortie', 'color' => '#123456', 'position' => 6,]);
        $concert = Event::factory()->ofType(EventTypeCode::Concert, 'Concert de Noël')->at('Cathédrale d\'Andohalo')->create();
        $retreat = Event::factory()->ofType(EventTypeCode::Recollection, 'Récollection de l\'Avent')->create();
        $other = Event::factory()->create(['event_type_id' => $outing->id, 'name' => 'Sortie',]);
        $placeId = $concert->place_id;

        $this->migration()->down();

        $this->assertSame('concert', DB::table('events')->where('id', $concert->id)->value('type'));
        $this->assertSame('Cathédrale d\'Andohalo', DB::table('events')->where('id', $concert->id)->value('location'));
        $this->assertSame('autre', DB::table('events')->where('id', $retreat->id)->value('type'));
        $this->assertSame('autre', DB::table('events')->where('id', $other->id)->value('type'));
        $this->assertNull(DB::table('events')->where('id', $other->id)->value('location'));
        $this->assertSame(1, DB::table('places')->count());

        $this->migration()->up();

        $this->assertSame($placeId, (int) DB::table('events')->where('id', $concert->id)->value('place_id'));
        $this->assertSame(EventFactory::typeId(EventTypeCode::Concert), (int) DB::table('events')->where('id', $concert->id)->value('event_type_id'));
        $this->assertSame(1, DB::table('places')->count());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function oldEvent(string $type, ?string $location): int
    {
        $now = now();

        return DB::table('events')->insertGetId([
            'name'       => 'Événement',
            'type'       => $type,
            'location'   => $location,
            'date_start' => '2026-11-28 14:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
