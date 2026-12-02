<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Messe chantée d'un chant (KAN-99) : saisie avec le chant (`mass_setting_id`, une au plus), renvoyée par la liste et la
// fiche (avec les autres chants du groupe), filtre du répertoire (`?mass_setting=`)
class SongMassSettingTest extends TestCase
{
    use RefreshDatabase;

    private MassSetting $boniface;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->boniface = MassSetting::create(['name' => 'Messe de saint Boniface', 'composer' => 'Lambillotte',]);
    }

    public function test_the_admin_adds_a_song_to_a_mass_setting(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $id = $this->postJson('/api/songs', $this->payload($this->boniface->id))
            ->assertCreated()
            ->assertJsonPath('data.mass_setting', ['id' => $this->boniface->id, 'name' => 'Messe de saint Boniface', 'composer' => 'Lambillotte',])
            ->json('data.id');

        $this->assertSame($this->boniface->id, Song::find($id)->mass_setting_id);
    }

    // Sans `mass_setting_id`, la messe chantée reste ; `null` la retire ; une autre la remplace
    public function test_the_mass_setting_is_kept_replaced_or_removed(): void
    {
        $angels = MassSetting::create(['name' => 'Messe des anges',]);
        $song = Song::create(['title' => 'Kyrie', 'mass_setting_id' => $this->boniface->id,]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Kyrie eleison',])
            ->assertOk()
            ->assertJsonPath('data.mass_setting.id', $this->boniface->id);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Kyrie', 'mass_setting_id' => $angels->id,])
            ->assertOk()
            ->assertJsonPath('data.mass_setting.name', 'Messe des anges');

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Kyrie', 'mass_setting_id' => null,])
            ->assertOk()
            ->assertJsonPath('data.mass_setting', null);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidMassSettings(): array
    {
        return [
            'inconnue'   => [999, 'Cette messe chantée n\'existe pas.',],
            'en lettres' => ['boniface', 'La messe chantée est invalide.',],
            'zéro'       => [0, 'La messe chantée est invalide.',],
            'trop grand' => [99999999999999999999, 'La messe chantée est invalide.',],
        ];
    }

    #[DataProvider('invalidMassSettings')]
    public function test_an_invalid_mass_setting_is_refused(mixed $massSettingId, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload($massSettingId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass_setting_id' => $message,]);
        $this->assertSame(0, Song::count());
    }

    // La fiche montre la messe chantée et tous ses chants (le front retire celui de la fiche)
    public function test_the_song_shows_its_mass_setting_and_the_songs_of_the_group(): void
    {
        $kyrie = Song::create(['title' => 'Kyrie', 'mass_setting_id' => $this->boniface->id,]);
        Song::create(['title' => 'Gloria', 'mass_setting_id' => $this->boniface->id,]);
        Song::create(['title' => 'Ave Maria',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$kyrie->id}")
            ->assertOk()
            ->assertJsonPath('data.mass_setting.name', 'Messe de saint Boniface')
            ->assertJsonPath('data.mass_setting.songs.*.title', ['Gloria', 'Kyrie',]);
    }

    public function test_a_song_without_mass_setting_shows_null(): void
    {
        $song = Song::create(['title' => 'Ave Maria',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")->assertOk()->assertJsonPath('data.mass_setting', null);
        $this->getJson('/api/songs')->assertOk()->assertJsonPath('data.0.mass_setting', null);
    }

    // Chaque ligne porte sa messe chantée (sans ses chants) ; le filtre ne garde que ses chants
    public function test_the_list_carries_and_filters_by_mass_setting(): void
    {
        Song::create(['title' => 'Kyrie', 'mass_setting_id' => $this->boniface->id,]);
        Song::create(['title' => 'Agnus Dei', 'mass_setting_id' => $this->boniface->id,]);
        Song::create(['title' => 'Ave Maria',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.0.mass_setting', ['id' => $this->boniface->id, 'name' => 'Messe de saint Boniface', 'composer' => 'Lambillotte',]);

        $this->getJson("/api/songs?mass_setting={$this->boniface->id}")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Agnus Dei', 'Kyrie',])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.songs_count', 3);

        $this->getJson('/api/songs?mass_setting=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass_setting' => 'Cette messe chantée n\'existe pas.',]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(mixed $massSettingId): array
    {
        return [
            'title'           => 'Kyrie',
            'sections'        => [['type' => 'couplet', 'text' => 'Kyrie eleison',],],
            'mass_setting_id' => $massSettingId,
        ];
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }
}
