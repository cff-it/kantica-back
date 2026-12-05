<?php

namespace Tests\Feature\User;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Préférences du compte (KAN-103) : informations de la liste du répertoire (auteur et catégories par défaut), thème et
// taille du texte des paroles ; chacun les siennes, seules les clés connues, les clés absentes restent
class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = User::factory()->create();
        $this->member->assignRole(RoleName::Member->value);
    }

    public function test_a_new_account_has_the_defaults(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/me/preferences')
            ->assertOk()
            ->assertExactJson(['data' => ['song_list_columns' => ['author', 'categories',], 'theme' => null, 'lyrics_size' => null, 'attendance_view' => null,],]);
    }

    // Seules les clés envoyées changent ; les autres restent
    public function test_the_preferences_are_saved_key_by_key(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson('/api/me/preferences', ['song_list_columns' => ['last_sung', 'mass_setting',],])
            ->assertOk()
            ->assertJsonPath('data.song_list_columns', ['last_sung', 'mass_setting',])
            ->assertJsonPath('data.theme', null);
        $this->patchJson('/api/me/preferences', ['theme' => 'dark', 'lyrics_size' => 2,])
            ->assertOk()
            ->assertJsonPath('data.song_list_columns', ['last_sung', 'mass_setting',]);
        $this->patchJson('/api/me/preferences', ['song_list_columns' => [],])->assertOk();

        $this->getJson('/api/me/preferences')
            ->assertOk()
            ->assertExactJson(['data' => ['song_list_columns' => [], 'theme' => 'dark', 'lyrics_size' => 2, 'attendance_view' => null,],]);
    }

    // Chacun les siennes : un autre compte garde les valeurs par défaut
    public function test_each_account_has_its_own_preferences(): void
    {
        Sanctum::actingAs($this->member);
        $this->patchJson('/api/me/preferences', ['theme' => 'light',])->assertOk();

        $other = User::factory()->create();
        $other->assignRole(RoleName::Admin->value);
        Sanctum::actingAs($other);

        $this->getJson('/api/me/preferences')->assertOk()->assertJsonPath('data.theme', null);
        // Seule la clé choisie est rangée : les valeurs par défaut ne sont pas figées en base (revue de la PR)
        $this->assertSame(['theme' => 'light',], $this->member->fresh()->preferences);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidPreferences(): array
    {
        return [
            'clé inconnue'          => [['font' => 'serif',], 'font', 'Cette préférence n\'existe pas.',],
            'liste attendue'        => [['song_list_columns' => 'author',], 'song_list_columns', 'Les informations de la liste doivent être envoyées sous forme de liste.',],
            'information inconnue'  => [['song_list_columns' => ['author', 'notes',],], 'song_list_columns.1', 'Cette information de la liste n\'existe pas.',],
            'information en double' => [['song_list_columns' => ['author', 'author',],], 'song_list_columns.1', 'Cette information est déjà dans la liste.',],
            'thème inconnu'         => [['theme' => 'blue',], 'theme', 'Le thème doit être clair ou sombre.',],
            'taille trop grande'    => [['lyrics_size' => 5,], 'lyrics_size', 'La taille du texte doit être comprise entre -3 et 4.',],
            'taille trop petite'    => [['lyrics_size' => -4,], 'lyrics_size', 'La taille du texte doit être comprise entre -3 et 4.',],
            'taille en texte'       => [['lyrics_size' => 'grand',], 'lyrics_size', 'La taille du texte doit être un nombre entier.',],
            'vue inconnue'          => [['attendance_view' => 'pupitres',], 'attendance_view', 'La vue de la saisie des présences doit être « Inscrits » ou « Toute la chorale ».',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPreferences')]
    public function test_invalid_preferences_are_refused(array $payload, string $field, string $message): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson('/api/me/preferences', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertNull($this->member->fresh()->preferences);
    }

    // Une valeur rangée invalide (écriture hors de l'application, colonne retirée depuis) revient à sa valeur par défaut, sans
    // erreur 500 (revue de la PR)
    public function test_invalid_stored_values_fall_back_to_the_defaults(): void
    {
        DB::table('users')->where('id', $this->member->id)->update([
            'preferences' => json_encode(['song_list_columns' => 'author', 'theme' => 'blue', 'lyrics_size' => 12, 'attendance_view' => 'tableau',]),
        ]);
        Sanctum::actingAs($this->member);

        $this->getJson('/api/me/preferences')
            ->assertOk()
            ->assertExactJson(['data' => ['song_list_columns' => ['author', 'categories',], 'theme' => null, 'lyrics_size' => null, 'attendance_view' => null,],]);

        DB::table('users')->where('id', $this->member->id)->update([
            'preferences' => json_encode(['song_list_columns' => ['author', 'notes', 'author', 7,],]),
        ]);

        $this->patchJson('/api/me/preferences', ['theme' => 'dark',])
            ->assertOk()
            ->assertJsonPath('data.song_list_columns', ['author',])
            ->assertJsonPath('data.theme', 'dark');
    }

    // Une taille envoyée en chaîne est rangée et renvoyée en entier (revue de la PR)
    public function test_the_lyrics_size_is_stored_as_an_integer(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->patchJson('/api/me/preferences', ['lyrics_size' => '3',])->assertOk();

        $this->assertSame(3, $response->json('data.lyrics_size'));
        $this->assertSame(3, $this->member->fresh()->preferences['lyrics_size']);
    }

    // Le thème et la taille du texte se remettent à « non enregistrés » (null)
    public function test_the_theme_and_the_lyrics_size_can_be_cleared(): void
    {
        Sanctum::actingAs($this->member);
        $this->patchJson('/api/me/preferences', ['theme' => 'dark', 'lyrics_size' => -3,])->assertOk();

        $this->patchJson('/api/me/preferences', ['theme' => null, 'lyrics_size' => null,])
            ->assertOk()
            ->assertJsonPath('data.theme', null)
            ->assertJsonPath('data.lyrics_size', null);
    }

    // Vue de la saisie des présences (KAN-121) : choisie, gardée, puis remise à « non choisie » (null)
    public function test_the_attendance_view_is_saved_and_can_be_cleared(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson('/api/me/preferences', ['attendance_view' => 'choir',])
            ->assertOk()
            ->assertJsonPath('data.attendance_view', 'choir');
        $this->patchJson('/api/me/preferences', ['theme' => 'dark',])->assertOk();
        $this->getJson('/api/me/preferences')->assertOk()->assertJsonPath('data.attendance_view', 'choir');
        $this->assertSame(['attendance_view' => 'choir', 'theme' => 'dark',], $this->member->fresh()->preferences);

        $this->patchJson('/api/me/preferences', ['attendance_view' => 'subscribers',])
            ->assertOk()
            ->assertJsonPath('data.attendance_view', 'subscribers');
        $this->patchJson('/api/me/preferences', ['attendance_view' => null,])
            ->assertOk()
            ->assertJsonPath('data.attendance_view', null);
    }

    public function test_a_guest_or_a_pending_account_cannot_reach_the_preferences(): void
    {
        $this->getJson('/api/me/preferences')->assertUnauthorized();
        $this->patchJson('/api/me/preferences', ['theme' => 'dark',])->assertUnauthorized();

        $pending = User::factory()->create(['status' => UserStatus::Pending,]);
        Sanctum::actingAs($pending);

        $this->getJson('/api/me/preferences')->assertForbidden();
        $this->patchJson('/api/me/preferences', ['theme' => 'dark',])->assertForbidden();
    }

    // Sous PostgreSQL, l'enregistrement verrouille le compte avant de relire ses préférences : deux enregistrements simultanés
    // passent l'un après l'autre, sans que le second efface le premier
    public function test_the_account_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->member);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->patchJson('/api/me/preferences', ['theme' => 'dark',])->assertOk();

        $this->assertNotEmpty(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "users"') && str_contains($sql, 'for update')));
    }
}
