<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\ChoirSetting;
use App\Models\Mass;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Heure d'une messe et « Messe dominicale » (KAN-106) : à la création (heure envoyée, sinon l'heure habituelle de la chorale ;
// case envoyée, sinon un dimanche ou un samedi soir, qui décide des éléments « Dimanche seulement »), à la duplication (celles
// de la source sans autre valeur), à la modification, et dans la liste et les programmes
class MassTimeTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    // Éléments « Dimanche seulement » de la structure de départ (KAN-107)
    private const array SUNDAY_ONLY = ['Gloria', '2e lecture', 'Credo',];

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        Sanctum::actingAs($this->member);
    }

    // Une messe anticipée du samedi soir, avec son heure et sa case
    public function test_a_mass_is_created_with_its_time_and_its_sunday_flag(): void
    {
        $response = $this->postJson('/api/masses', $this->payload('2026-11-28', ['time' => '18:30', 'is_sunday_mass' => true,]))
            ->assertCreated()
            ->assertJsonPath('data.time', '18:30')
            ->assertJsonPath('data.is_sunday_mass', true);

        $mass = Mass::findOrFail($response->json('data.id'));
        $this->assertSame('18:30', $mass->time);
        $this->assertTrue($mass->is_sunday_mass);
        $this->assertSame(self::STRUCTURE_LABELS, array_column($response->json('data.parts'), 'label'));
    }

    // Sans heure envoyée, l'heure habituelle des messes de la chorale ; sans réglage, aucune heure
    public function test_the_usual_time_of_the_choir_is_used_when_no_time_is_sent(): void
    {
        $this->postJson('/api/masses', $this->payload())->assertCreated()->assertJsonPath('data.time', null);

        $this->setUsualTime('10:00');

        $this->postJson('/api/masses', $this->payload())->assertCreated()->assertJsonPath('data.time', '10:00');
    }

    // Une heure vide envoyée (`null`) : une messe sans heure, même avec une heure habituelle
    public function test_a_null_time_creates_a_mass_without_time(): void
    {
        $this->setUsualTime('10:00');

        $this->postJson('/api/masses', $this->payload('2026-11-29', ['time' => null,]))
            ->assertCreated()
            ->assertJsonPath('data.time', null);
    }

    // Sans case envoyée : cochée un dimanche ou un samedi à partir de 16 h, avec l'heure envoyée ou l'heure habituelle
    #[DataProvider('proposedSundayMasses')]
    public function test_the_sunday_flag_is_proposed_from_the_date_and_the_time(string $date, ?string $time, bool $expected): void
    {
        $this->postJson('/api/masses', $this->payload($date, ['time' => $time,]))
            ->assertCreated()
            ->assertJsonPath('data.is_sunday_mass', $expected);
    }

    /**
     * @return array<string, array{string, string|null, bool}>
     */
    public static function proposedSundayMasses(): array
    {
        return [
            'dimanche'           => ['2026-11-29', null, true,],
            'samedi soir'        => ['2026-11-28', '18:00', true,],
            'samedi après-midi'  => ['2026-11-28', '15:30', false,],
            'samedi sans heure'  => ['2026-11-28', null, false,],
            'mercredi soir'      => ['2026-12-02', '18:00', false,],
        ];
    }

    public function test_the_usual_time_counts_for_the_proposed_sunday_flag(): void
    {
        $this->setUsualTime('18:00');

        $this->postJson('/api/masses', $this->payload('2026-11-28'))
            ->assertCreated()
            ->assertJsonPath('data.time', '18:00')
            ->assertJsonPath('data.is_sunday_mass', true);
    }

    // Une messe de semaine n'a pas les éléments « Dimanche seulement » ; les autres gardent leur ordre, numérotés de 1 à 18
    public function test_a_weekday_mass_has_no_sunday_only_elements(): void
    {
        $response = $this->postJson('/api/masses', $this->payload('2026-12-02'))->assertCreated();

        $this->assertSame(
            array_values(array_diff(self::STRUCTURE_LABELS, self::SUNDAY_ONLY)),
            array_column($response->json('data.parts'), 'label'),
        );
        $this->assertSame(range(1, 18), array_column($response->json('data.parts'), 'position'));
    }

    // La case décide des éléments, quelle que soit la date
    public function test_the_sunday_flag_decides_the_sunday_only_elements(): void
    {
        $this->postJson('/api/masses', $this->payload('2026-12-02', ['is_sunday_mass' => true,]))
            ->assertCreated()
            ->assertJsonCount(21, 'data.parts');
        $this->postJson('/api/masses', $this->payload('2026-11-29', ['is_sunday_mass' => false,]))
            ->assertCreated()
            ->assertJsonCount(18, 'data.parts')
            ->assertJsonPath('data.is_sunday_mass', false);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidFields(): array
    {
        $time = 'L\'heure doit être au format HH:MM (de 00:00 à 23:59).';
        $flag = 'La case « Messe dominicale » doit être cochée ou non.';

        return [
            'heure sans zéro'      => [['time' => '9:30',], 'time', $time,],
            'heure 24:00'          => [['time' => '24:00',], 'time', $time,],
            'heure avec secondes'  => [['time' => '10:00:00',], 'time', $time,],
            'heure « 10h00 »'      => [['time' => '10h00',], 'time', $time,],
            'heure en nombre'      => [['time' => 1000,], 'time', $time,],
            'case « oui »'         => [['is_sunday_mass' => 'oui',], 'is_sunday_mass', $flag,],
            'case vide'            => [['is_sunday_mass' => null,], 'is_sunday_mass', $flag,],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_refused(array $fields, string $field, string $message): void
    {
        $this->postJson('/api/masses', $this->payload('2026-11-29', $fields))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(0, Mass::count());
    }

    // La duplication recopie l'heure et la case de la source, sans autre valeur ; elle garde les éléments de la source
    public function test_the_copy_keeps_the_time_and_the_flag_of_the_source(): void
    {
        $source = $this->postJson('/api/masses', $this->payload('2026-11-28', ['time' => '18:00', 'is_sunday_mass' => true,]))
            ->json('data');

        $this->postJson("/api/masses/{$source['uuid']}/duplicate", $this->payload('2026-12-05'))
            ->assertCreated()
            ->assertJsonPath('data.time', '18:00')
            ->assertJsonPath('data.is_sunday_mass', true)
            ->assertJsonCount(21, 'data.parts');
    }

    // Même pour une date en semaine, la case de la source est recopiée sans être recalculée d'après la date (décision du
    // cadrage : la copie garde aussi les éléments de la source, Gloria, 2e lecture et Credo compris). L'écran envoie la case
    // qu'il propose d'après la nouvelle date ; seul un appel sans elle garde celle de la source (revue de la PR)
    public function test_a_sunday_mass_copied_to_a_weekday_stays_a_sunday_mass_without_flag(): void
    {
        $source = $this->postJson('/api/masses', $this->payload('2026-11-29'))->assertJsonPath('data.is_sunday_mass', true)->json('data');

        $this->postJson("/api/masses/{$source['uuid']}/duplicate", $this->payload('2026-12-02'))
            ->assertCreated()
            ->assertJsonPath('data.is_sunday_mass', true)
            ->assertJsonCount(21, 'data.parts');
    }

    public function test_the_copy_takes_the_time_and_the_flag_sent(): void
    {
        $this->setUsualTime('10:00');
        $source = $this->postJson('/api/masses', $this->payload('2026-11-29', ['time' => '09:00',]))->json('data');

        $this->postJson("/api/masses/{$source['uuid']}/duplicate", $this->payload('2026-12-02', ['time' => null, 'is_sunday_mass' => false,]))
            ->assertCreated()
            ->assertJsonPath('data.time', null)
            ->assertJsonPath('data.is_sunday_mass', false)
            ->assertJsonCount(21, 'data.parts');
    }

    // Modification : l'heure et la case envoyées ; absentes, inchangées ; `null` retire l'heure. Les éléments ne changent pas
    public function test_the_time_and_the_flag_are_updated_kept_or_cleared(): void
    {
        $mass = $this->createMass($this->member);
        $url = "/api/masses/{$mass->uuid}";

        $this->putJson($url, $this->payload('2026-11-29', ['time' => '11:00', 'is_sunday_mass' => false,]))
            ->assertOk()
            ->assertJsonPath('data.time', '11:00')
            ->assertJsonPath('data.is_sunday_mass', false);
        $this->putJson($url, $this->payload())
            ->assertOk()
            ->assertJsonPath('data.time', '11:00')
            ->assertJsonPath('data.is_sunday_mass', false);
        $this->putJson($url, $this->payload('2026-11-29', ['time' => null,]))->assertOk()->assertJsonPath('data.time', null);

        $this->assertSame(21, $mass->parts()->count());
    }

    // Le même jour, par heure, les messes sans heure à la fin ; une fois passées, de la plus tardive à la plus matinale
    public function test_masses_of_the_same_day_are_sorted_by_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
        $withoutTime = $this->createMassAt(null);
        $evening = $this->createMassAt('18:00');
        $morning = $this->createMassAt('07:00');

        $this->assertSame(
            [$morning, $evening, $withoutTime,],
            array_column($this->getJson('/api/masses')->json('data'), 'id'),
        );
        $this->assertSame(['07:00', '18:00', null,], array_column($this->getJson('/api/masses')->json('data'), 'time'));

        $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00', 'UTC'));
        $this->assertSame(
            [$evening, $morning, $withoutTime,],
            array_column($this->getJson('/api/masses?period=past')->json('data'), 'id'),
        );
    }

    // L'heure dans le programme des membres et dans le programme public ; la case dans le programme des membres
    public function test_the_programs_show_the_time(): void
    {
        $mass = Mass::findOrFail($this->postJson('/api/masses', $this->payload('2026-11-28', ['time' => '18:00',]))->json('data.id'));

        $this->getJson("/api/masses/{$mass->uuid}/program")
            ->assertOk()
            ->assertJsonPath('data.time', '18:00')
            ->assertJsonPath('data.is_sunday_mass', true);

        DB::table('masses')->where('id', $mass->id)->update(['status' => 'ready',]);
        $this->getJson("/api/public/masses/{$mass->uuid}")
            ->assertOk()
            ->assertJsonPath('data.time', '18:00')
            ->assertJsonMissingPath('data.is_sunday_mass');
    }

    // Migration : les messes existantes restent sans heure ; celles d'un dimanche deviennent des messes dominicales
    public function test_existing_sunday_masses_become_sunday_masses(): void
    {
        $migration = $this->migration();
        $migration->down();
        $ids = [];

        foreach (['2026-11-29', '2026-11-28', '2026-12-02',] as $date) {
            $ids[$date] = DB::table('masses')->insertGetId([
                'uuid'       => (string) Str::uuid(),
                'date'       => $date,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration->up();

        $this->assertTrue(Mass::findOrFail($ids['2026-11-29'])->is_sunday_mass);
        $this->assertFalse(Mass::findOrFail($ids['2026-11-28'])->is_sunday_mass);
        $this->assertFalse(Mass::findOrFail($ids['2026-12-02'])->is_sunday_mass);
        $this->assertSame([null,], Mass::query()->pluck('time')->unique()->values()->all());
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function payload(string $date = '2026-11-29', array $fields = []): array
    {
        return ['date' => $date, 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B', ...$fields,];
    }

    private function setUsualTime(?string $time): void
    {
        ChoirSetting::query()->updateOrCreate(['key' => 'mass_time',], ['value' => $time,]);
    }

    private function createMassAt(?string $time): int
    {
        return $this->postJson('/api/masses', $this->payload('2026-12-24', ['time' => $time,]))->assertCreated()->json('data.id');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_02_000012_add_time_and_sunday_mass_to_masses_table.php');
    }
}
