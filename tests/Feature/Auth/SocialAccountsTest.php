<?php

namespace Tests\Feature\Auth;

use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Notifications\SocialAccountLinkedNotification;
use App\Notifications\SocialAccountUnlinkedNotification;
use App\Repositories\UserRepository;
use App\Support\Pkce;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\Concerns\FakesSocialProviders;
use Tests\TestCase;

/**
 * « Comptes liés » du compte connecté (KAN-2) : liste (`GET /api/me/social-accounts`), liaison d'un compte Google ou Facebook
 * (`POST …/{provider}/redirect` puis `…/{provider}/callback`) et déliaison (`DELETE …/{provider}`).
 */
class SocialAccountsTest extends TestCase
{
    use FakesSocialProviders, RefreshDatabase;

    private const array UNLINKED = ['linked' => false, 'email' => null, 'name' => null, 'linked_at' => null, 'can_unlink' => false,];

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setUpSocialProviders();
    }

    // ── Liste ───────────────────────────────────────────────────────────

    public function test_each_offered_provider_has_its_line(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/me/social-accounts')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['provider' => 'google', 'available' => true, ...self::UNLINKED,],
                    ['provider' => 'facebook', 'available' => true, ...self::UNLINKED,],
                ],
            ]);
    }

    public function test_a_linked_account_shows_its_address_its_name_and_when_it_was_linked(): void
    {
        $this->travelTo('2026-12-06 08:30:00');
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Facebook);
        Sanctum::actingAs($user);

        $this->getJson('/api/me/social-accounts')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['provider' => 'google', 'available' => true, ...self::UNLINKED,],
                    [
                        'provider'   => 'facebook',
                        'available'  => true,
                        'linked'     => true,
                        'email'      => 'hery@yahoo.fr',
                        'name'       => 'Hery Rabe',
                        'linked_at'  => '2026-12-06T08:30:00+00:00',
                        'can_unlink' => true,
                    ],
                ],
            ]);
    }

    public function test_only_the_accounts_of_the_connected_account_are_listed(): void
    {
        $this->linkAccount(User::factory()->create(), SocialProvider::Google);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/me/social-accounts')
            ->assertOk()
            ->assertJsonPath('data.0.linked', false)
            ->assertJsonPath('data.1.linked', false);
    }

    public function test_a_provider_without_keys_is_listed_only_while_an_account_is_linked_to_it(): void
    {
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Facebook);
        $this->disableProvider(SocialProvider::Facebook);
        Sanctum::actingAs($user);

        // Encore lié : la ligne reste, pour pouvoir le délier ; « Lier » n'est plus possible
        $this->getJson('/api/me/social-accounts')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.provider', 'facebook')
            ->assertJsonPath('data.1.available', false)
            ->assertJsonPath('data.1.linked', true)
            ->assertJsonPath('data.1.can_unlink', true);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/me/social-accounts')
            ->assertOk()
            ->assertExactJson(['data' => [['provider' => 'google', 'available' => true, ...self::UNLINKED,],],]);

        $this->disableProvider(SocialProvider::Google);

        $this->getJson('/api/me/social-accounts')->assertOk()->assertExactJson(['data' => [],]);
    }

    // ── Garder un moyen de connexion ────────────────────────────────────

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: list<string>, 3: array<string, bool>}>
     */
    public static function loginMethods(): array
    {
        return [
            'mot de passe et un compte lié'                => [[], ['google',], [], ['google' => true,],],
            'mot de passe et deux comptes liés'            => [[], ['google', 'facebook',], [], ['google' => true, 'facebook' => true,],],
            'sans mot de passe, un compte lié'             => [['password' => null,], ['facebook',], [], ['facebook' => false,],],
            'sans mot de passe, deux comptes liés'         => [['password' => null,], ['google', 'facebook',], [], ['google' => true, 'facebook' => true,],],
            // Facebook n'est plus proposé : il ne connecte plus personne, Google est le seul moyen qui reste
            'sans mot de passe, l\'autre fournisseur retiré' => [['password' => null,], ['google', 'facebook',], ['facebook',], ['google' => false, 'facebook' => true,],],
            // Un mot de passe ne sert à rien sans l'adresse qui va avec (membre ajouté sans adresse)
            'sans adresse'                                 => [['mail' => null,], ['google',], [], ['google' => false,],],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $linked
     * @param  list<string>  $disabled
     * @param  array<string, bool>  $canUnlink
     */
    #[DataProvider('loginMethods')]
    public function test_an_account_always_keeps_a_way_to_log_in(array $attributes, array $linked, array $disabled, array $canUnlink): void
    {
        $user = User::factory()->create($attributes);

        foreach ($linked as $provider) {
            $this->linkAccount($user, SocialProvider::from($provider));
        }

        foreach ($disabled as $provider) {
            $this->disableProvider(SocialProvider::from($provider));
        }

        Sanctum::actingAs($user);

        // Ce que la liste annonce
        $this->assertSame(
            $canUnlink,
            collect($this->getJson('/api/me/social-accounts')->assertOk()->json('data'))
                ->where('linked', true)
                ->pluck('can_unlink', 'provider')
                ->all(),
        );

        // … est ce que la déliaison applique : les refus d'abord, qui ne changent rien
        foreach (array_keys(array_filter($canUnlink, fn (bool $allowed) => !$allowed)) as $provider) {
            $label = SocialProvider::from($provider)->label();

            $this->deleteJson("/api/me/social-accounts/{$provider}")
                ->assertStatus(409)
                ->assertExactJson([
                    'message' => "Ce compte {$label} est votre seul moyen de connexion : liez d'abord un autre compte, ou choisissez "
                        .'un mot de passe avec « Mot de passe oublié » sur l\'écran de connexion, ce qui le déliera.',
                    'code'    => SocialAuthException::LAST_LOGIN_METHOD,
                ]);
        }

        $this->assertSame(count($linked), $user->socialAccounts()->count());
        Notification::assertNothingSent();

        foreach (array_keys(array_filter($canUnlink)) as $provider) {
            $this->deleteJson("/api/me/social-accounts/{$provider}")->assertOk();

            $this->assertDatabaseMissing('user_social_accounts', ['user_id' => $user->id, 'provider' => $provider,]);

            // Un seul des deux se délie quand le compte n'a pas de mot de passe : l'autre devient le dernier moyen
            if ($user->password === null || $user->mail === null) {
                break;
            }
        }
    }

    public function test_the_second_of_two_linked_accounts_cannot_be_unlinked_without_a_password(): void
    {
        $user = User::factory()->create(['password' => null,]);
        $this->linkAccount($user, SocialProvider::Google);
        $this->linkAccount($user, SocialProvider::Facebook);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/me/social-accounts/google')
            ->assertOk()
            ->assertJsonPath('data.0.linked', false)
            ->assertJsonPath('data.1.linked', true)
            ->assertJsonPath('data.1.can_unlink', false);

        $this->deleteJson('/api/me/social-accounts/facebook')
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::LAST_LOGIN_METHOD);

        $this->assertSame(['facebook',], $user->socialAccounts()->pluck('provider')->map->value->all());
    }

    // ── Accès ───────────────────────────────────────────────────────────

    public function test_linked_accounts_need_a_connected_validated_account(): void
    {
        $calls = [
            ['GET', '/api/me/social-accounts',],
            ['POST', '/api/me/social-accounts/google/redirect',],
            ['POST', '/api/me/social-accounts/google/callback',],
            ['DELETE', '/api/me/social-accounts/google',],
        ];

        foreach ($calls as [$method, $uri]) {
            $this->json($method, $uri, ['code' => 'code', 'state' => 'state',])->assertUnauthorized();
        }

        Sanctum::actingAs(User::factory()->pending()->create());

        foreach ($calls as [$method, $uri]) {
            $this->json($method, $uri, ['code' => 'code', 'state' => 'state',])
                ->assertForbidden()
                ->assertJsonPath('code', 'ACCOUNT_PENDING_VALIDATION');
        }

        Sanctum::actingAs(User::factory()->unverified()->create());

        foreach ($calls as [$method, $uri]) {
            $this->json($method, $uri, ['code' => 'code', 'state' => 'state',])
                ->assertForbidden()
                ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_an_unknown_provider_is_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/me/social-accounts/twitter/redirect')->assertNotFound();
        $this->postJson('/api/me/social-accounts/twitter/callback', ['code' => 'code', 'state' => 'state',])->assertNotFound();
        $this->deleteJson('/api/me/social-accounts/twitter')->assertNotFound();
        $this->deleteJson('/api/me/social-accounts/GOOGLE')->assertNotFound();
    }

    // ── Lier ────────────────────────────────────────────────────────────

    public function test_the_departure_to_the_provider_is_the_same_as_for_a_login(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $google = $this->startLink(SocialProvider::Google);

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $google['url']);
        $this->assertSame(
            ['client_id', 'redirect_uri', 'response_type', 'scope', 'state', 'nonce', 'code_challenge', 'code_challenge_method', 'prompt',],
            array_keys($google['query']),
        );
        // Même adresse de retour que la connexion : une seule est déclarée chez le fournisseur, le front sait ce qu'il a demandé
        $this->assertSame('https://kantica.example/auth/google/callback', $google['query']['redirect_uri']);
        $this->assertSame($google['state'], $google['query']['state']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $google['state']);
        $this->assertSame('select_account', $google['query']['prompt']);

        $facebook = $this->startLink(SocialProvider::Facebook);

        $this->assertStringStartsWith('https://www.facebook.com/v27.0/dialog/oauth?', $facebook['url']);
        $this->assertSame('https://kantica.example/auth/facebook/callback', $facebook['query']['redirect_uri']);
        $this->assertArrayNotHasKey('auth_type', $facebook['query']);
    }

    public function test_the_return_of_google_links_its_account(): void
    {
        $this->travelTo('2026-12-06 08:30:00');
        // L'adresse du compte Kantica n'est pas celle du compte Google : la session suffit à prouver le compte
        $user = User::factory()->create(['mail' => 'hanta@chorale.example',]);
        $password = $user->password;
        $user->createToken('telephone');
        Sanctum::actingAs($user);

        $start = $this->startLink(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'provider'   => 'google',
                        'available'  => true,
                        'linked'     => true,
                        'email'      => 'hanta@gmail.com',
                        'name'       => 'Hanta Rasoa Rakoto',
                        'linked_at'  => '2026-12-06T08:30:00+00:00',
                        'can_unlink' => true,
                    ],
                    ['provider' => 'facebook', 'available' => true, ...self::UNLINKED,],
                ],
            ]);

        $this->assertDatabaseHas('user_social_accounts', [
            'user_id'          => $user->id,
            'provider'         => 'google',
            'provider_user_id' => self::GOOGLE_SUB,
            'email'            => 'hanta@gmail.com',
            'name'             => 'Hanta Rasoa Rakoto',
        ]);

        // Le compte ne change pas : ni son adresse, ni son mot de passe, ni ses sessions
        $user->refresh();
        $this->assertSame('hanta@chorale.example', $user->mail);
        $this->assertSame($password, $user->password);
        $this->assertSame(1, $user->tokens()->count());

        Notification::assertSentTo(
            $user,
            SocialAccountLinkedNotification::class,
            fn (SocialAccountLinkedNotification $notification) => $notification->provider === SocialProvider::Google
                && $notification->email === 'hanta@gmail.com',
        );
        Notification::assertCount(1);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['code'] === 'code-google'
            && $request['client_secret'] === self::GOOGLE_CLIENT_SECRET
            && $request['redirect_uri'] === 'https://kantica.example/auth/google/callback'
            && Pkce::challenge($request['code_verifier']) === $start['query']['code_challenge']);

        // Ce compte Google connecte désormais ce compte Kantica
        $this->app['auth']->forgetGuards();
        $token = $this->googleLogin()->assertOk()->assertJsonPath('status', 'authenticated')->json('token');
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $user->uuid);
    }

    public function test_the_return_of_facebook_links_its_account_even_without_address(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $start = $this->startLink(SocialProvider::Facebook);
        $this->facebookReturns(['email' => null,]);

        $this->postJson('/api/me/social-accounts/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertOk()
            ->assertJsonPath('data.0.linked', false)
            ->assertJsonPath('data.1.provider', 'facebook')
            ->assertJsonPath('data.1.linked', true)
            ->assertJsonPath('data.1.email', null)
            ->assertJsonPath('data.1.name', 'Hery Rabe');

        $this->assertDatabaseHas('user_social_accounts', [
            'user_id'          => $user->id,
            'provider'         => 'facebook',
            'provider_user_id' => self::FACEBOOK_ID,
            'email'            => null,
        ]);

        Notification::assertSentTo(
            $user,
            SocialAccountLinkedNotification::class,
            fn (SocialAccountLinkedNotification $notification) => $notification->provider === SocialProvider::Facebook
                && $notification->email === null,
        );
    }

    public function test_linking_from_the_account_never_takes_anything_away_from_it(): void
    {
        // Même adresse, pour laquelle Google fait foi : depuis une session, la liaison ajoute un moyen de connexion et rien d'autre
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $password = $user->password;
        $verifiedAt = $user->email_verified_at->toIso8601String();
        $user->createToken('telephone');
        $this->linkAccount($user, SocialProvider::Facebook);
        Sanctum::actingAs($user);

        $start = $this->startLink(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])->assertOk();

        $user->refresh();

        $this->assertSame($password, $user->password);
        $this->assertSame($verifiedAt, $user->email_verified_at->toIso8601String());
        $this->assertSame(1, $user->tokens()->count());
        $this->assertSame(2, $user->socialAccounts()->count());
    }

    public function test_a_second_account_of_the_same_provider_is_refused(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Deux demandes parties avant le premier retour (deux onglets), pour deux comptes Google différents
        $first = $this->startLink(SocialProvider::Google);
        $second = $this->startLink(SocialProvider::Google);

        $this->googleReturns($first['query']['nonce']);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $first['state'],])->assertOk();

        $this->googleReturns($second['query']['nonce'], ['sub' => 'un-autre-compte-google', 'email' => 'autre@gmail.com',]);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $second['state'],])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Un autre compte Google est déjà lié à ce compte Kantica : déliez-le d\'abord.',
                'code'    => SocialAuthException::PROVIDER_ALREADY_LINKED,
            ]);

        // Une fois lié, le départ lui-même est refusé : personne n'est envoyé chez Google pour rien
        $this->postJson('/api/me/social-accounts/google/redirect')
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_ALREADY_LINKED);

        $this->assertSame([self::GOOGLE_SUB,], $user->socialAccounts()->pluck('provider_user_id')->all());
        Notification::assertCount(1);
    }

    public function test_a_request_sent_twice_links_once_and_sends_one_mail(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->startLink(SocialProvider::Google);
        $second = $this->startLink(SocialProvider::Google);

        $this->googleReturns($first['query']['nonce']);
        $linked = $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $first['state'],])
            ->assertOk()
            ->json();

        // Le même compte Google revient par l'autre demande : déjà lié à ce compte, rien à faire
        $this->googleReturns($second['query']['nonce']);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $second['state'],])
            ->assertOk()
            ->assertExactJson($linked);

        // La même demande rejouée, elle, est refusée : son `state` a servi
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $second['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        $this->assertSame(1, $user->socialAccounts()->count());
        Notification::assertCount(1);
    }

    public function test_an_identity_linked_to_another_account_is_refused(): void
    {
        $owner = User::factory()->create();
        $this->linkAccount($owner, SocialProvider::Google);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $start = $this->startLink(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Ce compte Google est déjà lié à un autre compte Kantica.',
                'code'    => SocialAuthException::IDENTITY_ALREADY_LINKED,
            ]);

        $this->assertSame(1, $owner->socialAccounts()->count());
        $this->assertSame(0, $user->socialAccounts()->count());
        Notification::assertNothingSent();
    }

    public function test_a_provider_without_keys_cannot_be_linked(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $start = $this->startLink(SocialProvider::Facebook);
        $this->disableProvider(SocialProvider::Facebook);

        $this->postJson('/api/me/social-accounts/facebook/redirect')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'La connexion avec Facebook n\'est pas proposée.',
                'code'    => SocialAuthException::PROVIDER_DISABLED,
            ]);

        $this->postJson('/api/me/social-accounts/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertNotFound()
            ->assertJsonPath('code', SocialAuthException::PROVIDER_DISABLED);

        Http::assertNothingSent();
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_a_link_request_only_serves_the_account_that_made_it(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);
        $start = $this->startLink(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        // Le `state` d'un compte, présenté depuis la session d'un autre (lien piégé envoyé à quelqu'un de connecté)
        Sanctum::actingAs($other);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande de connexion avec Google a expiré ou a déjà servi : recommencez.',
                'code'    => SocialAuthException::STATE_INVALID,
            ]);

        // Présenté au mauvais compte, il est perdu : il ne sert plus au bon
        Sanctum::actingAs($user);
        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        Http::assertNothingSent();
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_a_link_request_never_serves_a_login_and_a_login_request_never_serves_a_link(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        Sanctum::actingAs($user);
        $link = $this->startLink(SocialProvider::Google);
        $login = $this->startLogin(SocialProvider::Google);
        $this->googleReturns($link['query']['nonce']);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $link['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        $this->googleReturns($login['query']['nonce']);

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $login['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        Http::assertNothingSent();
        $this->assertDatabaseCount('user_social_accounts', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_link_request_is_valid_for_ten_minutes(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $start = $this->startLink(SocialProvider::Facebook);
        $this->facebookReturns();

        $this->travel(11)->minutes();

        $this->postJson('/api/me/social-accounts/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande de connexion avec Facebook a expiré ou a déjà servi : recommencez.',
                'code'    => SocialAuthException::STATE_INVALID,
            ]);

        Http::assertNothingSent();
    }

    public function test_nothing_is_linked_when_the_provider_does_not_confirm_the_identity(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $start = $this->startLink(SocialProvider::Google);
        $this->googleAnswers(['error' => 'invalid_grant',], 400);

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertExactJson([
                'message' => 'Google n\'a pas confirmé votre identité : recommencez dans un instant.',
                'code'    => SocialAuthException::PROVIDER_FAILED,
            ]);

        $start = $this->startLink(SocialProvider::Facebook);
        $this->providerIsDown(SocialProvider::Facebook);

        $this->postJson('/api/me/social-accounts/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_FAILED);

        $this->assertSame(0, $user->socialAccounts()->count());
        Notification::assertNothingSent();
    }

    public function test_the_return_needs_its_code_and_its_state(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $message = 'Cette demande de connexion n\'est pas valide : recommencez.';

        $this->postJson('/api/me/social-accounts/google/callback', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => $message, 'state' => $message,]);

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => ['code',], 'state' => str_repeat('a', 256),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => $message, 'state' => $message,]);

        Http::assertNothingSent();
    }

    // ── Délier ──────────────────────────────────────────────────────────

    public function test_unlinking_removes_the_account_and_tells_its_owner(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $password = $user->password;
        $this->linkAccount($user, SocialProvider::Google);
        $facebook = $this->linkAccount($user, SocialProvider::Facebook);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/me/social-accounts/google')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['provider' => 'google', 'available' => true, ...self::UNLINKED,],
                    [
                        'provider'   => 'facebook',
                        'available'  => true,
                        'linked'     => true,
                        'email'      => 'hery@yahoo.fr',
                        'name'       => 'Hery Rabe',
                        'linked_at'  => $facebook->created_at->toIso8601String(),
                        'can_unlink' => true,
                    ],
                ],
            ]);

        $this->assertSame(['facebook',], $user->socialAccounts()->pluck('provider')->map->value->all());
        $this->assertSame($password, $user->refresh()->password);

        Notification::assertSentTo(
            $user,
            SocialAccountUnlinkedNotification::class,
            fn (SocialAccountUnlinkedNotification $notification) => $notification->provider === SocialProvider::Google
                && $notification->email === 'hanta@gmail.com',
        );
        Notification::assertCount(1);

        // Ce compte Google ne connecte plus le compte : il redevient une identité inconnue, à confirmer
        $this->app['auth']->forgetGuards();
        $this->googleLogin()
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_required')
            ->assertJsonPath('account_exists', true);

        // … et peut être lié de nouveau
        Sanctum::actingAs($user);
        $this->postJson('/api/me/social-accounts/google/redirect')->assertOk();
    }

    public function test_unlinking_closes_the_other_sessions_of_the_account(): void
    {
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Google);
        $current = $user->createToken('ordinateur')->plainTextToken;
        // Session ouverte ailleurs, peut-être par le compte Google qu'on délie : un jeton n'expire pas de lui-même
        $elsewhere = $user->createToken('ailleurs')->plainTextToken;
        $stranger = User::factory()->create();
        $stranger->createToken('telephone');

        $this->withToken($current)->deleteJson('/api/me/social-accounts/google')->assertOk();

        $this->assertSame(['ordinateur',], $user->tokens()->pluck('name')->all());
        $this->assertSame(1, $stranger->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($elsewhere)->getJson('/api/me/social-accounts')->assertUnauthorized();

        // La session depuis laquelle on délie reste ouverte
        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/me/social-accounts')->assertOk()->assertJsonPath('data.0.linked', false);
    }

    // ── Session relue compte verrouillé (revue de la PR) ────────────────

    public function test_a_session_closed_while_the_link_waits_for_the_account_links_nothing(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@chorale.example',]);
        $this->withToken($user->createToken('ordinateur')->plainTextToken);

        $start = $this->startLink(SocialProvider::Facebook);
        $this->facebookReturns();

        // Pendant l'aller-retour chez Facebook, le titulaire du compte choisit un nouveau mot de passe : toutes ses sessions
        // se ferment. Celle qui attendait le compte, encore ouverte quand sa requête est arrivée, n'y lie plus rien
        $this->whileWaitingForTheAccount(
            fn () => (new UserRepository)->resetPassword($user->fresh(), Hash::make('Nouveau-Mot-2026')),
        );

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/me/social-accounts/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertUnauthorized();

        $this->assertSame(0, $user->socialAccounts()->count());
        Notification::assertNothingSent();
    }

    public function test_a_session_closed_while_the_unlinking_waits_for_the_account_unlinks_nothing(): void
    {
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Google);
        $current = $user->createToken('ordinateur')->plainTextToken;
        $user->createToken('ailleurs');

        // Une déliaison faite ailleurs vient de fermer cette session : sa requête, arrivée juste avant, ne délie plus rien et
        // ne ferme pas la session qui l'a écartée
        $this->whileWaitingForTheAccount(fn () => $user->tokens()->where('name', 'ordinateur')->delete());

        $this->withToken($current)->deleteJson('/api/me/social-accounts/google')->assertUnauthorized();

        $this->assertSame(1, $user->socialAccounts()->count());
        $this->assertTrue($user->tokens()->where('name', 'ailleurs')->exists());
        Notification::assertNothingSent();
    }

    public function test_a_refused_unlinking_closes_no_session(): void
    {
        $user = User::factory()->create(['password' => null,]);
        $this->linkAccount($user, SocialProvider::Google);
        $current = $user->createToken('ordinateur')->plainTextToken;
        $user->createToken('telephone');

        $this->withToken($current)->deleteJson('/api/me/social-accounts/google')
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::LAST_LOGIN_METHOD);
        $this->withToken($current)->deleteJson('/api/me/social-accounts/facebook')
            ->assertNotFound()
            ->assertJsonPath('code', SocialAuthException::NOT_LINKED);

        $this->assertSame(2, $user->tokens()->count());
        $this->assertSame(1, $user->socialAccounts()->count());
        Notification::assertNothingSent();
    }

    public function test_an_account_that_is_not_linked_cannot_be_unlinked(): void
    {
        $user = User::factory()->create();
        // Le compte Google d'un autre ne compte pas
        $this->linkAccount(User::factory()->create(), SocialProvider::Google);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/me/social-accounts/google')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'Aucun compte Google n\'est lié à votre compte.',
                'code'    => SocialAuthException::NOT_LINKED,
            ]);

        $this->assertDatabaseCount('user_social_accounts', 1);
        Notification::assertNothingSent();
    }

    public function test_a_provider_without_keys_can_still_be_unlinked(): void
    {
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Facebook);
        $this->disableProvider(SocialProvider::Facebook);
        Sanctum::actingAs($user);

        // Dernier compte lié d'un fournisseur retiré : sa ligne disparaît de la liste
        $this->deleteJson('/api/me/social-accounts/facebook')
            ->assertOk()
            ->assertExactJson(['data' => [['provider' => 'google', 'available' => true, ...self::UNLINKED,],],]);

        $this->assertSame(0, $user->socialAccounts()->count());
    }

    // ── Verrous, cascade, mails ─────────────────────────────────────────

    public function test_the_account_is_locked_while_its_login_methods_change(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $start = $this->startLink(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $locks = function () use (&$queries): int {
            return count(array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, 'from "users"') && str_contains($sql, 'for update'),
            ));
        };

        $this->postJson('/api/me/social-accounts/google/callback', ['code' => 'code-google', 'state' => $start['state'],])->assertOk();

        $this->assertSame(1, $locks());
        // Le compte est verrouillé avant que ses comptes liés soient lus, puis écrits
        $lock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'for update')));
        $write = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'insert into "user_social_accounts"')));
        $this->assertLessThan($write, $lock);

        $queries = [];
        $this->deleteJson('/api/me/social-accounts/google')->assertOk();

        $this->assertSame(1, $locks());
        $lock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'for update')));
        $delete = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'delete from "user_social_accounts"')));
        $this->assertLessThan($delete, $lock);
    }

    public function test_deleting_an_account_removes_its_linked_accounts(): void
    {
        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Google);
        $this->linkAccount($user, SocialProvider::Facebook);
        $this->linkAccount(User::factory()->create(), SocialProvider::Google, 'un-autre-compte-google');

        $user->delete();

        $this->assertSame(['un-autre-compte-google',], DB::table('user_social_accounts')->pluck('provider_user_id')->all());
    }

    public function test_the_mails_are_queued_and_written_in_french(): void
    {
        $user = User::factory()->create();

        $linked = new SocialAccountLinkedNotification(SocialProvider::Google, 'hanta@gmail.com');

        $this->assertInstanceOf(ShouldQueue::class, $linked);
        $this->assertSame(['mail',], $linked->via($user));

        $mail = $linked->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Un compte Google est lié à votre compte Kantica', $mail->subject);
        $this->assertStringContainsString('Un compte Google (hanta@gmail.com) vient d\'être lié à votre compte Kantica', $html);
        $this->assertStringContainsString('Voir mes comptes liés', $html);
        $this->assertStringContainsString('https://kantica.example/profile/linked-accounts', $html);
        // Comment reprendre la main si ce n'est pas elle : une seule action
        $this->assertStringContainsString('« Mot de passe oublié »', $html);
        $this->assertStringContainsString('Toutes les sessions seront fermées et ce compte Google sera délié.', $html);
        $this->assertStringContainsString('Tous droits réservés.', $html);

        // Sans adresse (Facebook n'en donne pas toujours), pas de parenthèses vides
        $html = (string) (new SocialAccountLinkedNotification(SocialProvider::Facebook, null))->toMail($user)->render();

        $this->assertStringContainsString('Un compte Facebook vient d\'être lié à votre compte Kantica', $html);

        $unlinked = new SocialAccountUnlinkedNotification(SocialProvider::Facebook, 'hery@yahoo.fr');

        $this->assertInstanceOf(ShouldQueue::class, $unlinked);
        $this->assertSame(['mail',], $unlinked->via($user));

        $mail = $unlinked->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Un compte Facebook n\'est plus lié à votre compte Kantica', $mail->subject);
        $this->assertStringContainsString('Le compte Facebook (hery@yahoo.fr) n\'est plus lié à votre compte Kantica', $html);
        $this->assertStringContainsString('Les sessions ouvertes sur vos autres appareils ont été fermées.', $html);
        $this->assertStringContainsString('« Mot de passe oublié »', $html);

        $html = (string) (new SocialAccountUnlinkedNotification(SocialProvider::Google, null))->toMail($user)->render();

        $this->assertStringContainsString('Le compte Google n\'est plus lié à votre compte Kantica', $html);

        foreach ([$html, (string) $linked->toMail($user)->render(),] as $rendered) {
            foreach (['All rights reserved', 'Regards', 'Hello', 'trouble clicking',] as $english) {
                $this->assertStringNotContainsString($english, $rendered);
            }
        }
    }
}
