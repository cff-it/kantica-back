<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\AssignSongToMassPartAction;
use App\DTOs\Mass\AssignSongToMassPartDTO;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET /api/masses/{mass} (KAN-7, KAN-17) : la messe composée, avec ses parties dans l'ordre liturgique, le cantique de
// chacune et son ordre de chant
class ShowMassTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
    }

    public function test_the_composition_lists_the_parts_with_their_song_and_order(): void
    {
        $song = $this->venezDivinMessie();
        $song->categories()->create(['name' => 'Préparation', 'color' => '#123456', 'family' => 'theme',]);
        $this->assign('Chant d\'entrée', $song->id);
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk();

        // Les éléments de la structure (KAN-107), dans leur ordre, avec leur type et ce qu'ils acceptent
        $this->assertSame(self::STRUCTURE_LABELS, array_column($response->json('data.parts'), 'label'));
        $this->assertSame(range(1, 21), array_column($response->json('data.parts'), 'position'));
        $response->assertJsonPath('data.parts.3.kind', 'lecture')
            ->assertJsonPath('data.parts.3.allows_song', false)
            ->assertJsonPath('data.parts.3.allows_text', true)
            ->assertJsonPath('data.parts.3.text', null)
            ->assertJsonPath('data.parts.4.label', 'Psaume')
            ->assertJsonPath('data.parts.4.allows_song', true)
            ->assertJsonPath('data.parts.8.label', 'Credo')
            ->assertJsonPath('data.parts.8.allows_text', true)
            ->assertJsonPath('data.parts.1.category_id', DB::table('song_categories')->where('name', 'Kyrie')->value('id'));

        $entry = $response->json('data.parts.0');
        $this->assertSame('chant', $entry['kind']);
        $this->assertSame('Venez, divin Messie', $entry['song']['title']);
        $this->assertSame(['Préparation',], array_column($entry['song']['categories'], 'name'));
        $this->assertSame(['refrain', 'couplet', 'couplet', 'couplet',], array_column($entry['song']['sections'], 'type'));
        $this->assertSame([null, 1, 2, 3,], array_column($entry['song']['sections'], 'display_number'));
        // Ordre du répertoire par défaut, toutes les sections cochées
        $this->assertSame($song->sections->pluck('id')->all(), array_column($entry['order'], 'section_id'));
        $this->assertSame([true, true, true, true,], array_column($entry['order'], 'selected'));
        $this->assertSame('R · C1 · C2 · C3', $entry['summary']);

        // Partie vide
        $response->assertJsonPath('data.parts.1.song', null)
            ->assertJsonPath('data.parts.1.order', [])
            ->assertJsonPath('data.parts.1.summary', null)
            ->assertJsonPath('data.liturgical_season', 'advent');
    }

    // Le nombre de requêtes ne dépend pas du nombre de parties composées
    public function test_the_composition_runs_the_same_queries_whatever_the_number_of_songs(): void
    {
        $this->assign('Chant d\'entrée', $this->venezDivinMessie()->id);
        Sanctum::actingAs($this->member);
        $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk();
        $few = $this->countQueries(fn () => $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk());

        foreach (['Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion (chant 1)', 'Envoi',] as $name) {
            $this->assign($name, $this->venezDivinMessie()->id);
        }
        $many = $this->countQueries(fn () => $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk());

        $this->assertSame($few, $many);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_composition(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk()->assertJsonCount(21, 'data.parts');
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function roles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')->assertNotFound();
        $this->getJson('/api/masses/abc')->assertNotFound();
    }

    // Le rôle est contrôlé sur la route, avec la classe : un compte sans rôle reçoit un 403, même pour une messe inconnue
    public function test_an_account_without_role_cannot_read_the_composition(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/masses/{$this->mass->uuid}")->assertForbidden();
        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')->assertForbidden();
    }

    public function test_a_guest_cannot_read_the_composition(): void
    {
        $this->getJson("/api/masses/{$this->mass->uuid}")->assertUnauthorized();
    }

    private function assign(string $partName, int $songId): void
    {
        app(AssignSongToMassPartAction::class)(
            new AssignSongToMassPartDTO($this->mass->id, $this->part($this->mass, $partName)->id, $songId),
        );
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
