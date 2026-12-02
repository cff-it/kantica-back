<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Dernière fois chanté (KAN-103, information de la liste au choix) : la messe la plus récente, jusqu'au jour de la chorale
// compris, où le chant a été chanté
class SongLastSungTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->travelTo('2026-12-02 10:00:00');
        $user = User::factory()->create();
        $user->assignRole(RoleName::Member->value);
        Sanctum::actingAs($user);
    }

    public function test_the_list_gives_the_date_of_the_last_mass_until_today(): void
    {
        $gloria = $this->song('Gloria');
        $kyrie = $this->song('Kyrie');
        $this->song('Sanctus');
        $this->sing($gloria, '2026-11-01');
        $this->sing($gloria, '2026-11-29');
        $this->sing($gloria, '2026-12-25');
        $this->sing($kyrie, '2026-12-02');

        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Gloria', 'Kyrie', 'Sanctus',])
            ->assertJsonPath('data.*.last_sung_at', ['2026-11-29', '2026-12-02', null,]);
    }

    // Une messe à venir ne compte pas encore
    public function test_a_future_mass_does_not_count(): void
    {
        $this->sing($this->song('Gloria'), '2026-12-03');

        $this->getJson('/api/songs')->assertOk()->assertJsonPath('data.0.last_sung_at', null);
    }

    // Une sous-requête : le nombre de requêtes ne dépend pas du nombre de lignes
    public function test_the_query_count_does_not_depend_on_the_rows(): void
    {
        $this->sing($this->song('Chant 0'), '2026-11-01');
        $one = $this->listQueryCount();

        foreach (range(1, 4) as $index) {
            $this->sing($this->song('Chant '.$index), '2026-11-0'.$index);
        }

        $this->assertSame($one, $this->listQueryCount());
    }

    private function song(string $title): int
    {
        return Song::create(['title' => $title,])->id;
    }

    private function sing(int $songId, string $date): void
    {
        $massId = DB::table('masses')->insertGetId([
            'uuid'            => (string) Str::uuid(),
            'date'            => $date,
            'liturgical_name' => 'Messe du '.$date,
            'prayer_cycle'    => 'A',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        $partId = DB::table('mass_parts')->insertGetId([
            'mass_id'           => $massId,
            'mass_part_type_id' => DB::table('mass_part_types')->value('id'),
            'label'             => 'Chant d\'entrée',
            'uuid'              => (string) str()->uuid(),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
        DB::table('mass_songs')->insert([
            'mass_part_id' => $partId,
            'song_id'      => $songId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    private function listQueryCount(): int
    {
        $this->getJson('/api/songs')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/songs')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
