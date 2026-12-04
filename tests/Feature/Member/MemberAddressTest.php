<?php

namespace Tests\Feature\Member;

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Repositories\UserRepository;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\BuildsMemberRecords;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

// Adresses des comptes (KAN-113) : un compte est désigné par son UUID dans les routes `/api/members/{member}` et
// `/api/users/{user}` et dans le lien de vérification de l'adresse email, plus par son numéro. Le rôle est contrôlé avant
// que le compte soit cherché : 403 avant tout 404, comme avant
class MemberAddressTest extends TestCase
{
    use BuildsMemberRecords, CreatesMembers, RefreshDatabase;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private const string UNKNOWN_UUID = '6f1c2a9e-3b7d-4c8e-9a0f-1d2e3c4b5a69';

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        Mail::fake();
        Notification::fake();
        $this->member = $this->member('Rakoto', 'Hery', 'T');
    }

    // Un compte reçoit un UUID à sa création, qu'il s'inscrive ou qu'il soit ajouté par le bureau, renvoyé avec lui (création,
    // compte connecté, liste des membres, gestion des rôles)
    public function test_a_new_account_gets_a_uuid(): void
    {
        $registered = $this->postJson('/api/register', [
            'mail'                  => 'choriste@example.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertCreated()->json('user.uuid');

        $this->assertMatchesRegularExpression(self::UUID, $registered);
        $this->assertSame($registered, User::query()->where('mail', 'choriste@example.com')->value('uuid'));

        $bureau = $this->userWithRole(RoleName::Bureau);
        Sanctum::actingAs($bureau);
        $created = $this->postJson('/api/members', $this->recordPayload(['mail' => 'hanta.razafy@example.com',]))
            ->assertCreated()
            ->json('data.uuid');

        $this->assertMatchesRegularExpression(self::UUID, $created);
        $this->assertNotSame($registered, $created);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $bureau->uuid);
        $this->assertContains($this->member->uuid, $this->getJson('/api/members')->assertOk()->json('data.*.uuid'));

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->assertContains($this->member->uuid, $this->getJson('/api/users')->assertOk()->json('data.*.uuid'));
    }

    // Les routes des fiches désignent le membre par son UUID, en minuscules ou en majuscules ; son numéro ne mène plus nulle
    // part, et l'export (`/members/export`) n'est pas pris pour une fiche
    public function test_member_routes_use_the_uuid(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/members/{$this->member->uuid}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->member->id)
            ->assertJsonPath('data.uuid', $this->member->uuid);
        $this->getJson('/api/members/'.strtoupper($this->member->uuid))->assertOk()->assertJsonPath('data.id', $this->member->id);
        $this->putJson("/api/members/{$this->member->uuid}/voice", ['voice' => 'B',])
            ->assertOk()
            ->assertJsonPath('data.uuid', $this->member->uuid);
        $this->getJson("/api/members/{$this->member->id}")->assertNotFound();
        $this->putJson("/api/members/{$this->member->id}/voice", ['voice' => 'B',])->assertNotFound();
        $this->getJson("/api/members/{$this->member->uuid}x")->assertNotFound();
        $this->getJson('/api/members/export?format=csv')->assertOk();
    }

    // Même chose pour les routes de l'admin (« Gestion des rôles »)
    public function test_account_routes_use_the_uuid(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->getJson("/api/users/{$this->member->uuid}")->assertOk()->assertJsonPath('data.uuid', $this->member->uuid);
        $this->putJson('/api/users/'.strtoupper($this->member->uuid).'/role', ['role' => RoleName::Bureau->value,])
            ->assertOk()
            ->assertJsonPath('data.uuid', $this->member->uuid);
        $this->assertTrue($this->member->refresh()->hasRole(RoleName::Bureau->value));
        $this->getJson("/api/users/{$this->member->id}")->assertNotFound();
        $this->putJson("/api/users/{$this->member->id}/role", ['role' => RoleName::Member->value,])->assertNotFound();
    }

    // UUID bien formé mais inconnu : 404 pour qui a le droit, 403 pour les autres (le rôle passe avant)
    public function test_an_unknown_uuid_is_not_found_after_the_role_check(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson('/api/members/'.self::UNKNOWN_UUID)->assertNotFound();
        $this->putJson('/api/members/'.self::UNKNOWN_UUID.'/voice', ['voice' => 'B',])->assertNotFound();
        $this->postJson('/api/members/'.self::UNKNOWN_UUID.'/validate')->assertNotFound();
        $this->getJson('/api/users/'.self::UNKNOWN_UUID)->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        $this->getJson('/api/members/'.self::UNKNOWN_UUID)->assertForbidden();
        $this->putJson('/api/members/'.self::UNKNOWN_UUID.'/voice', ['voice' => 'B',])->assertForbidden();
        $this->postJson('/api/members/'.self::UNKNOWN_UUID.'/validate')->assertForbidden();
        $this->getJson("/api/members/{$this->member->uuid}")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson('/api/users/'.self::UNKNOWN_UUID)->assertNotFound();
        $this->putJson('/api/users/'.self::UNKNOWN_UUID.'/role', ['role' => RoleName::Member->value,])->assertNotFound();
    }

    // Toutes les routes de l'API connectée qui nomment `{member}` ou `{user}`, lues dans le routeur : une route future y entre
    // d'elle-même. Avec un corps valide pour chacune, la traduction de l'UUID donne 0 pour un compte inconnu, et chaque action
    // doit répondre 404 (une action qui ne lirait pas le compte travaillerait sur 0). Une route qui exigerait d'autres champs
    // répondrait 422 : le message nomme la route, dont il faut alors compléter le corps. Le lien de vérification, signé, a son
    // propre test
    public function test_every_account_route_answers_404_for_an_unknown_uuid(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        // `voice` n'a pas le même sens dans la fiche (voix précise, S1) et sur la route de la voix (groupe, S) : un corps à part
        $body = $this->recordPayload(['role' => RoleName::Member->value,]);
        $voiceBody = ['voice' => 'B',];
        $routes = collect(Route::getRoutes()->getRoutes())->filter(
            fn (RoutingRoute $route) => (str_contains($route->uri(), '{member}') || str_contains($route->uri(), '{user}'))
                && $route->getName() !== 'verification.verify',
        );
        $calls = 0;

        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD',]) as $method) {
                $uri = '/'.str_replace(['{member}', '{user}',], self::UNKNOWN_UUID, $route->uri());
                $status = $this->json($method, $uri, str_ends_with($uri, '/voice') ? $voiceBody : $body)->status();

                $this->assertSame(404, $status, "{$method} {$uri} répond {$status} au lieu de 404.");
                $calls++;
            }
        }

        // Fiche, modification, voix et validation d'un membre, compte et rôle (KAN-113), au moins
        $this->assertGreaterThanOrEqual(6, $calls);
    }

    // Le lien de vérification de l'adresse porte l'UUID du compte, plus son numéro ; un lien signé avec le numéro (envoyé
    // avant KAN-113) ne mène plus nulle part, et un lien signé pour un compte inconnu non plus
    public function test_the_verification_link_carries_the_uuid(): void
    {
        $user = User::factory()->pending()->unverified()->create();
        $url = (new VerifyEmailNotification())->toMail($user)->actionUrl;

        $this->assertStringContainsString("/email/verify/{$user->uuid}/", $url);
        $this->getJson($url)->assertOk();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());

        $other = User::factory()->pending()->unverified()->create();
        $this->getJson($this->signedVerificationUrl((string) $other->id, sha1($other->mail)))->assertNotFound();
        $this->getJson($this->signedVerificationUrl(self::UNKNOWN_UUID, sha1($other->mail)))->assertNotFound();
        $this->assertFalse($other->refresh()->hasVerifiedEmail());
    }

    // La traduction de `{member}` et de `{user}` ne cherche jamais une valeur qui n'est pas un UUID : sous PostgreSQL, la
    // comparaison avec la colonne `uuid` finirait en erreur 500
    public function test_a_value_that_is_not_a_uuid_is_never_looked_up(): void
    {
        DB::enableQueryLog();

        $this->assertNull(app(UserRepository::class)->idForUuid('42'));
        $this->assertNull(app(UserRepository::class)->idForUuid('pas-un-uuid'));
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($this->member->id, app(UserRepository::class)->idForUuid(strtoupper($this->member->uuid)));
        $this->assertNull(app(UserRepository::class)->idForUuid(self::UNKNOWN_UUID));
        DB::disableQueryLog();
    }

    // L'UUID est unique en base
    public function test_the_uuid_is_unique(): void
    {
        $other = $this->member('Rabe', 'Soa');

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('users')->where('id', $other->id)->update(['uuid' => $this->member->uuid,]);
    }

    // Migration : chaque compte existant reçoit un UUID, différent des autres ; le retour arrière retire la colonne
    public function test_the_migration_gives_existing_accounts_a_uuid(): void
    {
        $migration = $this->uuidMigration();
        $migration->down();
        $ids = collect(['a@example.com', 'b@example.com', 'c@example.com',])->map(fn (string $mail) => DB::table('users')->insertGetId([
            'mail'       => $mail,
            'password'   => 'secret',
            'status'     => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $migration->up();

        $uuids = DB::table('users')->whereIn('id', $ids->push($this->member->id))->pluck('uuid');
        $this->assertCount(4, $uuids->filter(fn (?string $uuid) => $uuid !== null && preg_match(self::UUID, $uuid) === 1));
        $this->assertCount(4, $uuids->unique());
        $this->assertTrue(Str::isUuid($uuids->first()));
    }

    private function signedVerificationUrl(string $user, string $hash): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['user' => $user, 'hash' => $hash,]);
    }

    private function uuidMigration(): Migration
    {
        return require database_path('migrations/2026_12_04_000002_add_uuid_to_users_table.php');
    }
}
