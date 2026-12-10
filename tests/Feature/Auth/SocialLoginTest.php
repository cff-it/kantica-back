<?php

namespace Tests\Feature\Auth;

use App\DTOs\Auth\SocialStateDTO;
use App\Enums\SocialIntent;
use App\Enums\SocialProvider;
use App\Enums\UserStatus;
use App\Exceptions\SocialAuthException;
use App\Http\Controllers\PasswordResetController;
use App\Models\User;
use App\Notifications\SocialAccountLinkedNotification;
use App\Notifications\VerifyEmailNotification;
use App\Repositories\UserRepository;
use App\Services\Social\SocialStateStore;
use App\Services\Social\SocialTicketStore;
use App\Support\Pkce;
use Database\Seeders\RoleSeeder;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Hashing\HashManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\Concerns\FakesSocialProviders;
use Tests\TestCase;

/**
 * Connexion par Google et par Facebook (KAN-2), sans compte connecté : fournisseurs proposés, départ
 * (`POST /api/auth/{provider}/redirect`), retour (`POST /api/auth/{provider}/callback`), puis création du compte
 * (`POST /api/auth/social/register`) ou liaison à un compte existant (`POST /api/auth/social/link`).
 */
class SocialLoginTest extends TestCase
{
    use FakesSocialProviders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Notification::fake();
        $this->setUpSocialProviders();
    }

    // ── Fournisseurs proposés ───────────────────────────────────────────

    public function test_providers_with_their_two_keys_are_offered(): void
    {
        $this->getJson('/api/auth/providers')->assertOk()->assertExactJson(['data' => ['google', 'facebook',],]);

        $this->disableProvider(SocialProvider::Facebook);

        $this->getJson('/api/auth/providers')->assertOk()->assertExactJson(['data' => ['google',],]);
    }

    public function test_a_provider_without_one_of_its_keys_is_not_offered(): void
    {
        config(['services.google.client_secret' => '', 'services.facebook.client_id' => null,]);

        $this->getJson('/api/auth/providers')->assertOk()->assertExactJson(['data' => [],]);

        foreach (['google', 'facebook',] as $provider) {
            $label = ucfirst($provider);

            $this->postJson("/api/auth/{$provider}/redirect")
                ->assertNotFound()
                ->assertExactJson([
                    'message' => "La connexion avec {$label} n'est pas proposée.",
                    'code'    => SocialAuthException::PROVIDER_DISABLED,
                ]);

            $this->postJson("/api/auth/{$provider}/callback", ['code' => 'code', 'state' => 'state',])
                ->assertNotFound()
                ->assertJsonPath('code', SocialAuthException::PROVIDER_DISABLED);
        }

        Http::assertNothingSent();
    }

    public function test_an_unknown_provider_is_not_found(): void
    {
        $this->postJson('/api/auth/twitter/redirect')->assertNotFound();
        $this->postJson('/api/auth/twitter/callback', ['code' => 'code', 'state' => 'state',])->assertNotFound();
        $this->postJson('/api/auth/GOOGLE/redirect')->assertNotFound();
    }

    // ── Départ vers le fournisseur ──────────────────────────────────────

    public function test_the_google_address_carries_the_state_the_nonce_and_the_pkce_challenge(): void
    {
        $start = $this->startLogin(SocialProvider::Google);

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $start['url']);
        $this->assertSame(
            ['client_id', 'redirect_uri', 'response_type', 'scope', 'state', 'nonce', 'code_challenge', 'code_challenge_method', 'prompt',],
            array_keys($start['query']),
        );
        $this->assertSame(self::GOOGLE_CLIENT_ID, $start['query']['client_id']);
        $this->assertSame('https://kantica.example/auth/google/callback', $start['query']['redirect_uri']);
        $this->assertSame('code', $start['query']['response_type']);
        $this->assertSame('openid email profile', $start['query']['scope']);
        $this->assertSame($start['state'], $start['query']['state']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $start['state']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $start['query']['nonce']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $start['query']['code_challenge']);
        $this->assertSame('S256', $start['query']['code_challenge_method']);
        $this->assertSame('select_account', $start['query']['prompt']);

        // Ni le secret du client ni le vérificateur PKCE ne partent vers le navigateur
        $this->assertStringNotContainsString(self::GOOGLE_CLIENT_SECRET, $start['url']);
        $this->assertArrayNotHasKey('code_verifier', $start['query']);

        // Chaque demande a son `state`, son nonce et son vérificateur
        $other = $this->startLogin(SocialProvider::Google);

        $this->assertNotSame($start['state'], $other['state']);
        $this->assertNotSame($start['query']['nonce'], $other['query']['nonce']);
        $this->assertNotSame($start['query']['code_challenge'], $other['query']['code_challenge']);
    }

    public function test_the_facebook_address_carries_the_state(): void
    {
        $start = $this->startLogin(SocialProvider::Facebook);

        $this->assertStringStartsWith('https://www.facebook.com/v27.0/dialog/oauth?', $start['url']);
        $this->assertSame(
            [
                'client_id'     => self::FACEBOOK_APP_ID,
                'redirect_uri'  => 'https://kantica.example/auth/facebook/callback',
                'response_type' => 'code',
                'scope'         => 'public_profile,email',
                'state'         => $start['state'],
            ],
            $start['query'],
        );
        $this->assertStringNotContainsString(self::FACEBOOK_APP_SECRET, $start['url']);
    }

    public function test_facebook_is_asked_again_for_a_refused_permission(): void
    {
        $this->assertSame('rerequest', $this->startLogin(SocialProvider::Facebook, ['rerequest' => true,])['query']['auth_type']);
        $this->assertArrayNotHasKey('auth_type', $this->startLogin(SocialProvider::Facebook, ['rerequest' => false,])['query']);

        $this->postJson('/api/auth/facebook/redirect', ['rerequest' => 'peut-être',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rerequest' => 'La demande n\'est pas valide.',]);
    }

    public function test_pkce_is_sent_to_facebook_only_when_configured(): void
    {
        $this->assertArrayNotHasKey('code_challenge', $this->startLogin(SocialProvider::Facebook)['query']);

        config(['services.facebook.pkce' => true,]);
        $start = $this->startLogin(SocialProvider::Facebook);
        $this->facebookReturns();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $start['query']['code_challenge']);
        $this->assertSame('S256', $start['query']['code_challenge_method']);

        $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])->assertOk();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v27.0/oauth/access_token'
            && Pkce::challenge($request['code_verifier']) === $start['query']['code_challenge']);
    }

    public function test_the_return_address_comes_from_the_configuration_never_from_the_request(): void
    {
        $response = $this->withHeaders(['Origin' => 'https://pirate.example', 'X-Forwarded-Host' => 'pirate.example', 'Referer' => 'https://pirate.example/login',])
            ->postJson('/api/auth/google/redirect', ['redirect_uri' => 'https://pirate.example/auth/google/callback',])
            ->assertOk();

        parse_str((string) parse_url($response->json('url'), PHP_URL_QUERY), $query);

        $this->assertSame('https://kantica.example/auth/google/callback', $query['redirect_uri']);
    }

    // ── Retour : `state` ────────────────────────────────────────────────

    public function test_the_google_code_is_exchanged_with_the_secret_and_the_pkce_verifier(): void
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($start) {
            return $request->method() === 'POST'
                && $request->url() === 'https://oauth2.googleapis.com/token'
                && $request->isForm()
                && array_keys($request->data()) === ['grant_type', 'code', 'client_id', 'client_secret', 'redirect_uri', 'code_verifier',]
                && $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'code-google'
                && $request['client_id'] === self::GOOGLE_CLIENT_ID
                && $request['client_secret'] === self::GOOGLE_CLIENT_SECRET
                && $request['redirect_uri'] === 'https://kantica.example/auth/google/callback'
                // Le vérificateur envoyé est bien celui dont le condensé est parti avec la demande
                && preg_match('/^[A-Za-z0-9]{64}$/', $request['code_verifier']) === 1
                && Pkce::challenge($request['code_verifier']) === $start['query']['code_challenge'];
        });
    }

    public function test_an_unknown_state_is_refused_before_any_call_to_the_provider(): void
    {
        $this->startLogin(SocialProvider::Google);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => str_repeat('a', 48),])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande de connexion avec Google a expiré ou a déjà servi : recommencez.',
                'code'    => SocialAuthException::STATE_INVALID,
            ]);

        Http::assertNothingSent();
    }

    public function test_a_state_serves_only_once(): void
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])->assertOk();

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        Http::assertSentCount(1);
    }

    public function test_a_state_serves_only_one_of_two_returns_that_arrive_together(): void
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce']);
        $other = null;

        // Deux retours arrivent ensemble avec le même `state` : l'autre le consomme pendant que celui-ci, qui vient de le
        // lire, ne l'a pas encore retiré
        Event::listen(function (CacheHit $event) use ($start, &$other) {
            if ($other === null && str_starts_with($event->key, 'social:state:')) {
                // La consommation de l'autre relit le `state` : elle ne doit pas rappeler cet écouteur
                $other = false;
                $other = app(SocialStateStore::class)->consume($start['state'], SocialProvider::Google, SocialIntent::Login, null);
            }
        });

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        $this->assertInstanceOf(SocialStateDTO::class, $other);
        Http::assertNothingSent();
    }

    public function test_a_state_is_valid_for_ten_minutes(): void
    {
        $valid = $this->startLogin(SocialProvider::Google);
        $expired = $this->startLogin(SocialProvider::Google);

        $this->travel(9)->minutes();
        $this->googleReturns($valid['query']['nonce']);
        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $valid['state'],])->assertOk();

        $this->travel(2)->minutes();
        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $expired['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        Http::assertSentCount(1);
    }

    public function test_a_state_only_serves_the_provider_that_received_it(): void
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->facebookReturns();

        $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande de connexion avec Facebook a expiré ou a déjà servi : recommencez.',
                'code'    => SocialAuthException::STATE_INVALID,
            ]);

        // Présenté au mauvais fournisseur, il est perdu : il ne sert plus au bon
        $this->googleReturns($start['query']['nonce']);
        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::STATE_INVALID);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function invalidCallbacks(): array
    {
        return [
            'rien'           => [[], ['code', 'state',],],
            'sans code'      => [['state' => 'state',], ['code',],],
            'sans state'     => [['code' => 'code',], ['state',],],
            'listes'         => [['code' => ['code',], 'state' => ['state',],], ['code', 'state',],],
            'code aberrant'  => [['code' => str_repeat('a', 4097), 'state' => 'state',], ['code',],],
            'state aberrant' => [['code' => 'code', 'state' => str_repeat('a', 256),], ['state',],],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $fields
     */
    #[DataProvider('invalidCallbacks')]
    public function test_a_callback_without_its_code_or_its_state_is_refused(array $body, array $fields): void
    {
        $this->postJson('/api/auth/google/callback', $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(array_fill_keys($fields, 'Cette demande de connexion n\'est pas valide : recommencez.'));

        Http::assertNothingSent();
    }

    // ── Retour : ce que Google répond ───────────────────────────────────

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function refusedIdTokens(): array
    {
        return [
            'autre émetteur'            => [['iss' => 'https://accounts.pirate.example',],],
            'sans émetteur'             => [['iss' => null,],],
            'autre destinataire'        => [['aud' => 'un-autre-client.apps.googleusercontent.com',],],
            'destinataires en liste'    => [['aud' => [self::GOOGLE_CLIENT_ID,],],],
            'expiré'                    => [['exp' => 1700000000,],],
            'sans expiration'           => [['exp' => null,],],
            'nonce d\'une autre demande' => [['nonce' => str_repeat('n', 32),],],
            'sans nonce'                => [['nonce' => null,],],
            'sans identifiant'          => [['sub' => null,],],
            'identifiant vide'          => [['sub' => '',],],
            'identifiant en nombre'     => [['sub' => 110169484474386,],],
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('refusedIdTokens')]
    public function test_a_google_identity_token_that_fails_a_check_is_refused(array $claims): void
    {
        User::factory()->create(['mail' => 'hanta@gmail.com',]);

        $this->googleLogin($claims)
            ->assertStatus(503)
            ->assertExactJson([
                'message' => 'Google n\'a pas confirmé votre identité : recommencez dans un instant.',
                'code'    => SocialAuthException::PROVIDER_FAILED,
            ]);

        $this->assertDatabaseCount('user_social_accounts', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * @return array<string, array{0: mixed, 1: int}>
     */
    public static function unusableGoogleAnswers(): array
    {
        return [
            'code refusé'             => [['error' => 'invalid_grant', 'error_description' => 'Bad Request',], 400,],
            'secret refusé'           => [['error' => 'invalid_client', 'error_description' => 'Unauthorized',], 401,],
            'panne'                   => ['<html>Service Unavailable</html>', 503,],
            'sans jeton d\'identité'   => [['access_token' => 'jeton', 'token_type' => 'Bearer',], 200,],
            'jeton qui n\'est pas JWT' => [['id_token' => 'pas-un-jwt',], 200,],
            'jeton illisible'         => [['id_token' => 'a.%%%.c',], 200,],
            'jeton sans objet'        => [['id_token' => 'a.'.base64_encode('"texte"').'.c',], 200,],
            'jeton en liste'          => [['id_token' => ['a.b.c',],], 200,],
        ];
    }

    #[DataProvider('unusableGoogleAnswers')]
    public function test_an_unusable_answer_from_google_is_refused(mixed $body, int $status): void
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->googleAnswers($body, $status);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_FAILED);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_provider_that_does_not_answer_is_reported_without_any_secret_in_the_log(): void
    {
        Log::spy();

        $start = $this->startLogin(SocialProvider::Google);
        $this->providerIsDown(SocialProvider::Google);

        $this->postJson('/api/auth/google/callback', ['code' => 'code-google-secret', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_FAILED);

        $start = $this->startLogin(SocialProvider::Facebook);
        $this->providerIsDown(SocialProvider::Facebook);

        $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook-secret', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertExactJson([
                'message' => 'Facebook n\'a pas confirmé votre identité : recommencez dans un instant.',
                'code'    => SocialAuthException::PROVIDER_FAILED,
            ]);

        Log::shouldHaveReceived('warning')->twice()->withArgs(function (string $message, array $context = []) {
            $written = $message.json_encode($context);

            foreach (['code-google-secret', 'code-facebook-secret', self::GOOGLE_CLIENT_SECRET, self::FACEBOOK_APP_SECRET, 'cURL',] as $secret) {
                if (str_contains($written, $secret)) {
                    return false;
                }
            }

            return str_starts_with($message, 'Connexion par Google : ') || str_starts_with($message, 'Connexion par Facebook : ');
        });
    }

    // ── Retour : ce que Facebook répond ─────────────────────────────────

    public function test_the_facebook_code_is_exchanged_then_the_profile_is_read_with_the_proof(): void
    {
        $start = $this->startLogin(SocialProvider::Facebook);
        $this->facebookReturns();

        $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertOk()
            ->assertJsonPath('identity.email', 'hery@yahoo.fr');

        Http::assertSentCount(2);

        // Le secret part dans le corps d'un POST, jamais dans une adresse
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://graph.facebook.com/v27.0/oauth/access_token'
            && $request->isForm()
            && $request->data() === [
                'client_id'     => self::FACEBOOK_APP_ID,
                'client_secret' => self::FACEBOOK_APP_SECRET,
                'redirect_uri'  => 'https://kantica.example/auth/facebook/callback',
                'code'          => 'code-facebook',
            ]);

        Http::assertSent(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->method() === 'GET'
                && str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/me?')
                && $query === [
                    'fields'          => 'id,name,first_name,last_name,email',
                    'access_token'    => self::FACEBOOK_ACCESS_TOKEN,
                    'appsecret_proof' => hash_hmac('sha256', self::FACEBOOK_ACCESS_TOKEN, self::FACEBOOK_APP_SECRET),
                ];
        });
    }

    /**
     * @return array<string, array{0: array{0: mixed, 1: int}|null, 1: array{0: mixed, 1: int}|null}>
     */
    public static function unusableFacebookAnswers(): array
    {
        $refused = ['error' => ['message' => 'This authorization code has been used.', 'type' => 'OAuthException', 'code' => 100,],];

        return [
            'code refusé'            => [[$refused, 400,], null,],
            'échange sans jeton'     => [[['token_type' => 'bearer',], 200,], null,],
            'jeton vide'             => [[['access_token' => '',], 200,], null,],
            'panne à l\'échange'      => [['<html>Erreur</html>', 500,], null,],
            'profil refusé'          => [null, [$refused, 400,],],
            'profil illisible'       => [null, ['<html>Erreur</html>', 200,],],
            'profil sans identifiant' => [null, [['name' => 'Hery Rabe', 'email' => 'hery@yahoo.fr',], 200,],],
            'identifiant vide'       => [null, [['id' => '', 'name' => 'Hery Rabe',], 200,],],
            'identifiant en liste'   => [null, [['id' => ['10226489123456789',],], 200,],],
        ];
    }

    /**
     * @param  array{0: mixed, 1: int}|null  $token
     * @param  array{0: mixed, 1: int}|null  $profile
     */
    #[DataProvider('unusableFacebookAnswers')]
    public function test_an_unusable_answer_from_facebook_is_refused(?array $token, ?array $profile): void
    {
        $start = $this->startLogin(SocialProvider::Facebook);
        $this->facebookReturns();

        if ($token !== null) {
            $this->facebookTokenAnswers(...$token);
        }

        if ($profile !== null) {
            $this->facebookProfileAnswers(...$profile);
        }

        $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],])
            ->assertStatus(503)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_FAILED);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_facebook_identifier_is_kept_as_text_and_a_malformed_address_is_ignored(): void
    {
        // L'identifiant est une longue suite de chiffres : gardé en texte, même rendu en nombre
        $this->facebookLogin(['id' => 10226489123456789, 'email' => 'pas-une-adresse',])
            ->assertOk()
            ->assertJsonPath('identity.email', null)
            ->assertJsonPath('can_register', false);

        $user = User::factory()->create();
        $this->linkAccount($user, SocialProvider::Facebook, '10226489123456789');

        $this->facebookLogin(['id' => 10226489123456789,])->assertOk()->assertJsonPath('status', 'authenticated');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function addressesThatCouldCarryMarkup(): array
    {
        return [
            'lien Markdown entre guillemets' => ['"[cliquez](https://pirate.example)"@example.com',],
            'balise entre guillemets'        => ['"<a>"@example.com',],
            'domaine en adresse IP'          => ['hanta@[127.0.0.1]',],
        ];
    }

    // Formes rares que PHP tient pour valables : reprises dans un mail en Markdown, elles y deviendraient un lien
    #[DataProvider('addressesThatCouldCarryMarkup')]
    public function test_an_address_that_could_carry_markup_into_a_mail_is_ignored(string $address): void
    {
        $this->googleLogin(['email' => $address,])
            ->assertOk()
            ->assertJsonPath('identity.email', null)
            ->assertJsonPath('can_register', false);

        $this->facebookLogin(['email' => $address,])
            ->assertOk()
            ->assertJsonPath('identity.email', null)
            ->assertJsonPath('can_register', false);
    }

    // ── Retour : identité déjà liée ─────────────────────────────────────

    public function test_a_linked_identity_logs_in(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($user, SocialProvider::Google);

        $response = $this->googleLogin()->assertOk()->assertJsonStructure(['status', 'token',]);

        $this->assertSame(['status', 'token',], array_keys($response->json()));
        $response->assertJsonPath('status', 'authenticated');

        $this->withToken($response->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.uuid', $user->uuid);

        Notification::assertNothingSent();
    }

    public function test_an_account_is_recognised_by_the_identifier_never_by_the_address(): void
    {
        // Le compte lié à l'identité a une autre adresse ; un autre compte porte l'adresse que Google donne
        $linked = User::factory()->create(['mail' => 'ancienne-adresse@example.com',]);
        $this->linkAccount($linked, SocialProvider::Google);
        User::factory()->create(['mail' => 'hanta@gmail.com',]);

        $token = $this->googleLogin()->assertOk()->assertJsonPath('status', 'authenticated')->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $linked->uuid);
        $this->assertDatabaseCount('user_social_accounts', 1);
    }

    public function test_the_address_and_the_name_shown_in_linked_accounts_follow_the_provider(): void
    {
        $user = User::factory()->create();
        $account = $this->linkAccount($user, SocialProvider::Google);

        $this->googleLogin(['email' => 'hanta.rakoto@gmail.com', 'name' => 'Hanta Rakoto',])->assertOk();

        $this->assertSame('hanta.rakoto@gmail.com', $account->refresh()->email);
        $this->assertSame('Hanta Rakoto', $account->name);
        // L'adresse du compte Kantica, elle, ne change pas
        $this->assertSame($user->mail, $user->refresh()->mail);
    }

    public function test_a_pending_account_logs_in_and_stays_pending(): void
    {
        $user = User::factory()->pending()->create();
        $this->linkAccount($user, SocialProvider::Facebook);

        $token = $this->facebookLogin()->assertOk()->assertJsonPath('status', 'authenticated')->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.status', UserStatus::Pending->value);
        $this->getJson('/api/songs')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_PENDING_VALIDATION');
    }

    // ── Retour : identité que personne ne porte ─────────────────────────

    public function test_an_identity_unlinked_while_the_login_waits_for_the_account_opens_no_session(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($user, SocialProvider::Google);

        // L'identité est encore liée quand Google la rend ; le titulaire du compte choisit un nouveau mot de passe, qui délie
        // ses comptes et ferme ses sessions, avant que le jeton soit émis
        $this->whileWaitingForTheAccount(
            fn () => (new UserRepository)->resetPassword($user->fresh(), Hash::make('Nouveau-Mot-2026')),
        );

        // Elle n'est plus celle d'aucun compte : la personne confirme, comme pour une première connexion
        $this->googleLogin()
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_required')
            ->assertJsonPath('account_exists', true)
            ->assertJsonMissingPath('token');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_an_identity_with_a_new_address_can_create_an_account(): void
    {
        $response = $this->googleLogin()->assertOk();

        $response->assertExactJson([
            'status'                => 'confirmation_required',
            'ticket'                => $response->json('ticket'),
            'provider'              => 'google',
            'identity'              => ['email' => 'hanta@gmail.com', 'name' => 'Hanta Rasoa Rakoto',],
            'account_exists'        => false,
            'link_without_password' => false,
            'can_register'          => true,
        ]);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $response->json('ticket'));

        // Rien n'est créé au retour du fournisseur : la personne choisit d'abord
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_social_accounts', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_an_existing_account_is_never_linked_at_the_return_of_the_provider(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);

        $this->googleLogin()
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_required')
            ->assertJsonPath('account_exists', true)
            // Adresse Gmail : Google fait foi, la liaison se confirmera sans mot de passe
            ->assertJsonPath('link_without_password', true)
            ->assertJsonPath('can_register', false)
            ->assertJsonMissingPath('token');

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function googleAddresses(): array
    {
        return [
            'adresse Gmail vérifiée'                 => [['email' => 'hanta@gmail.com', 'email_verified' => true,], true,],
            'adresse Gmail en majuscules'            => [['email' => 'Hanta@GMAIL.com', 'email_verified' => true,], true,],
            'vérification rendue en texte'           => [['email' => 'hanta@gmail.com', 'email_verified' => 'true',], true,],
            'adresse Gmail non vérifiée'             => [['email' => 'hanta@gmail.com', 'email_verified' => false,], false,],
            'adresse Gmail sans indication'          => [['email' => 'hanta@gmail.com', 'email_verified' => null,], false,],
            'domaine Workspace vérifié'              => [['email' => 'hanta@chorale.example', 'email_verified' => true, 'hd' => 'chorale.example',], true,],
            'domaine Workspace non vérifié'          => [['email' => 'hanta@chorale.example', 'email_verified' => false, 'hd' => 'chorale.example',], false,],
            'autre adresse, vérifiée'                => [['email' => 'hanta@yahoo.fr', 'email_verified' => true,], false,],
            'adresse qui contient gmail.com'         => [['email' => 'hanta@gmail.com.pirate.example', 'email_verified' => true,], false,],
            'domaine qui finit comme Gmail'          => [['email' => 'hanta@notgmail.com', 'email_verified' => true,], false,],
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('googleAddresses')]
    public function test_google_vouches_only_for_a_verified_gmail_or_workspace_address(array $claims, bool $trusted): void
    {
        User::factory()->create(['mail' => strtolower($claims['email']),]);

        $this->googleLogin($claims)
            ->assertOk()
            ->assertJsonPath('account_exists', true)
            ->assertJsonPath('link_without_password', $trusted);
    }

    public function test_facebook_never_vouches_for_an_address(): void
    {
        User::factory()->create(['mail' => 'hery@yahoo.fr',]);

        $this->facebookLogin()
            ->assertOk()
            ->assertJsonPath('provider', 'facebook')
            ->assertJsonPath('account_exists', true)
            ->assertJsonPath('link_without_password', false)
            ->assertJsonPath('can_register', false);

        // Même pour une adresse Gmail : Facebook ne dit pas si elle a été vérifiée
        User::factory()->create(['mail' => 'hery@gmail.com',]);

        $this->facebookLogin(['email' => 'hery@gmail.com',])->assertOk()->assertJsonPath('link_without_password', false);
    }

    public function test_the_account_of_an_address_is_found_whatever_its_case(): void
    {
        User::factory()->create(['mail' => 'Hanta@Gmail.com',]);

        $this->googleLogin(['email' => 'hanta@gmail.com',])
            ->assertOk()
            ->assertJsonPath('account_exists', true)
            ->assertJsonPath('can_register', false);
    }

    public function test_a_facebook_identity_without_address_can_only_be_linked(): void
    {
        $this->facebookLogin(['email' => null,])
            ->assertOk()
            ->assertJsonPath('identity', ['email' => null, 'name' => 'Hery Rabe',])
            ->assertJsonPath('account_exists', false)
            ->assertJsonPath('link_without_password', false)
            ->assertJsonPath('can_register', false);
    }

    // ── Création du compte ──────────────────────────────────────────────

    public function test_a_google_identity_creates_a_pending_account_without_password(): void
    {
        $ticket = $this->ticketOf($this->googleLogin(['email' => 'Hanta@Gmail.com',]));

        $response = $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'uuid', 'mail', 'status', 'roles',],])
            ->assertJsonPath('user.mail', 'hanta@gmail.com')
            ->assertJsonPath('user.status', UserStatus::Pending->value)
            ->assertJsonPath('user.email_verified', true)
            ->assertJsonPath('user.roles', ['membre',]);

        $user = User::where('mail', 'hanta@gmail.com')->firstOrFail();

        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertNull($user->password);
        // Google fait foi pour une adresse Gmail : pas de mail de vérification
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('membre'));
        $this->assertSame('Rakoto', $user->last_name);
        $this->assertSame(['Hanta', 'Rasoa',], $user->firstnames->pluck('first_name')->all());
        $this->assertSame([true, false,], $user->firstnames->pluck('default')->all());
        Notification::assertNothingSent();

        $this->assertDatabaseHas('user_social_accounts', [
            'user_id'          => $user->id,
            'provider'         => 'google',
            'provider_user_id' => self::GOOGLE_SUB,
            'email'            => 'Hanta@Gmail.com',
            'name'             => 'Hanta Rasoa Rakoto',
        ]);

        // Le jeton connecte le compte : en attente, fiche à remplir, nom et prénom repris de Google
        $this->withToken($response->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.status', UserStatus::Pending->value)
            ->assertJsonPath('data.profile.completed', false)
            ->assertJsonPath('data.profile.last_name', 'Rakoto')
            ->assertJsonPath('data.profile.first_name', 'Hanta Rasoa');

        // La connexion suivante par Google le retrouve
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->googleLogin()->assertOk()->assertJsonPath('status', 'authenticated');
    }

    public function test_a_facebook_identity_creates_an_account_whose_address_stays_to_verify(): void
    {
        $ticket = $this->ticketOf($this->facebookLogin());

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertCreated()
            ->assertJsonPath('user.mail', 'hery@yahoo.fr')
            ->assertJsonPath('user.email_verified', false);

        $user = User::where('mail', 'hery@yahoo.fr')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->password);
        $this->assertSame('Rabe', $user->last_name);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        Notification::assertCount(1);
    }

    public function test_an_identity_without_names_creates_an_account_with_an_empty_record(): void
    {
        $ticket = $this->ticketOf($this->googleLogin(['name' => null, 'given_name' => null, 'family_name' => null,]));

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])->assertCreated();

        $user = User::where('mail', 'hanta@gmail.com')->firstOrFail();

        $this->assertNull($user->last_name);
        $this->assertSame(0, $user->firstnames()->count());
        $this->assertNull($user->socialAccounts()->firstOrFail()->name);
    }

    public function test_names_too_long_for_the_record_are_cut(): void
    {
        $ticket = $this->ticketOf($this->googleLogin([
            'given_name'  => str_repeat('a', 60).'  '.str_repeat('b', 60),
            'family_name' => "  Rakoto\n".str_repeat('c', 300),
        ]));

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])->assertCreated();

        $user = User::where('mail', 'hanta@gmail.com')->firstOrFail();

        $this->assertSame(100, mb_strlen($user->last_name));
        $this->assertStringStartsWith('Rakoto c', $user->last_name);
        $this->assertSame([str_repeat('a', 60), str_repeat('b', 39),], $user->firstnames->pluck('first_name')->all());
    }

    public function test_an_account_created_by_a_provider_has_no_password_until_it_chooses_one(): void
    {
        $this->postJson('/api/auth/social/register', ['ticket' => $this->ticketOf($this->googleLogin()),])->assertCreated();
        $user = User::where('mail', 'hanta@gmail.com')->firstOrFail();

        foreach (['', 'password', 'null',] as $password) {
            $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => $password,])
                ->assertStatus($password === '' ? 422 : 401);
        }

        // « Mot de passe oublié » lui en donne un. Comme tout nouveau mot de passe, il délie le compte Google
        $this->postJson('/api/password/reset', [
            'mail'                  => 'hanta@gmail.com',
            'token'                 => Password::broker()->createToken($user),
            'password'              => 'Nouveau-Chant7',
            'password_confirmation' => 'Nouveau-Chant7',
        ])->assertOk()->assertExactJson(['message' => PasswordResetController::RESET_AND_UNLINKED,]);

        $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => 'Nouveau-Chant7',])->assertOk();
        $this->assertSame(0, $user->socialAccounts()->count());

        // … qui se lie de nouveau en une confirmation à la connexion suivante par Google, sans toucher au mot de passe
        $ticket = $this->ticketOf($this->googleLogin()->assertJsonPath('link_without_password', true));
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])->assertOk();

        $this->assertSame(1, $user->socialAccounts()->count());
        $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => 'Nouveau-Chant7',])->assertOk();
    }

    public function test_no_account_is_created_without_address(): void
    {
        $ticket = $this->ticketOf($this->facebookLogin(['email' => null,]));

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Facebook ne nous a pas donné votre adresse email : elle est nécessaire pour créer un compte.',
                'code'    => SocialAuthException::EMAIL_MISSING,
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_no_second_account_is_created_for_an_address(): void
    {
        $ticket = $this->ticketOf($this->googleLogin());
        // Le compte apparaît après le retour de Google (inscription dans un autre onglet), sous une autre casse
        User::factory()->create(['mail' => 'HANTA@gmail.com',]);

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Un compte Kantica existe déjà avec cette adresse : liez-le plutôt que d\'en créer un autre.',
                'code'    => SocialAuthException::EMAIL_TAKEN,
            ]);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_social_accounts', 0);

        // Le ticket sert encore : la personne lie ce compte au lieu d'en créer un
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])->assertOk();
    }

    public function test_an_address_taken_between_the_check_and_the_write_is_refused_without_error(): void
    {
        $ticket = $this->ticketOf($this->googleLogin());
        User::factory()->create(['mail' => 'hanta@gmail.com',]);

        // Course : le contrôle ne voit pas encore le compte, l'index unique de l'adresse fait foi
        $this->partialMock(UserRepository::class, function (MockInterface $mock) {
            $mock->shouldReceive('findByMailIgnoringCase')->andReturnNull();
        });

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::EMAIL_TAKEN);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_no_account_is_created_for_an_identity_linked_meanwhile(): void
    {
        $ticket = $this->ticketOf($this->googleLogin());
        $this->linkAccount(User::factory()->create(), SocialProvider::Google);

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::IDENTITY_ALREADY_LINKED);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_ticket_creates_only_one_account(): void
    {
        $ticket = $this->ticketOf($this->googleLogin());

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])->assertCreated();

        $this->postJson('/api/auth/social/register', ['ticket' => $ticket,])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande a expiré : recommencez la connexion.',
                'code'    => SocialAuthException::TICKET_INVALID,
            ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_ticket_is_valid_for_fifteen_minutes(): void
    {
        $valid = $this->ticketOf($this->googleLogin());
        $expired = $this->ticketOf($this->facebookLogin());

        $this->travel(14)->minutes();
        $this->postJson('/api/auth/social/register', ['ticket' => $valid,])->assertCreated();

        $this->travel(2)->minutes();
        $this->postJson('/api/auth/social/register', ['ticket' => $expired,])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);
        $this->postJson('/api/auth/social/link', ['ticket' => $expired, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_unknown_or_missing_ticket_is_refused(): void
    {
        $this->postJson('/api/auth/social/register', ['ticket' => str_repeat('a', 64),])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);

        $message = 'Cette demande n\'est pas valide : recommencez la connexion.';

        foreach ([[], ['ticket' => '',], ['ticket' => ['a',],], ['ticket' => str_repeat('a', 256),],] as $body) {
            $this->postJson('/api/auth/social/register', $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['ticket' => $message,]);
        }

        $this->postJson('/api/auth/social/link', [])->assertUnprocessable()->assertJsonValidationErrors(['ticket' => $message,]);

        $this->assertDatabaseCount('users', 0);
    }

    // ── Liaison à un compte existant ────────────────────────────────────

    public function test_a_gmail_identity_is_linked_to_the_account_of_its_address_once_confirmed(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $password = $user->password;
        $user->createToken('telephone');
        $ticket = $this->ticketOf($this->googleLogin());

        $response = $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])->assertOk();

        $this->assertSame(['token',], array_keys($response->json()));
        $this->assertDatabaseHas('user_social_accounts', [
            'user_id'          => $user->id,
            'provider'         => 'google',
            'provider_user_id' => self::GOOGLE_SUB,
            'email'            => 'hanta@gmail.com',
        ]);

        // Adresse déjà vérifiée : le compte garde son mot de passe et ses sessions
        $this->assertSame($password, $user->refresh()->password);
        $this->assertSame(2, $user->tokens()->count());

        Notification::assertSentTo(
            $user,
            SocialAccountLinkedNotification::class,
            fn (SocialAccountLinkedNotification $notification) => $notification->provider === SocialProvider::Google
                && $notification->email === 'hanta@gmail.com',
        );
        Notification::assertCount(1);

        $this->withToken($response->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $user->uuid);

        // Le ticket a servi ; la connexion suivante par Google entre directement
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);
        $this->googleLogin()->assertOk()->assertJsonPath('status', 'authenticated');
    }

    public function test_the_provider_alone_takes_over_an_account_whose_address_was_never_verified(): void
    {
        // Quelqu'un a créé le compte avec l'adresse d'un autre : son mot de passe, sa session, son compte Facebook
        $user = User::factory()->unverified()->pending()->create(['mail' => 'hanta@gmail.com', 'password' => Hash::make('Mot-De-Passe-Du-Pirate1'),]);
        $pirateToken = $user->createToken('pirate')->plainTextToken;
        $this->linkAccount($user, SocialProvider::Facebook, 'facebook-du-pirate', 'pirate@example.com');

        // La personne qui tient vraiment l'adresse arrive par Google et confirme
        $token = $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()),])->assertOk()->json('token');

        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);
        $this->assertSame(['google',], $user->socialAccounts()->pluck('provider')->map->value->all());
        $this->assertSame(1, $user->tokens()->count());

        $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => 'Mot-De-Passe-Du-Pirate1',])->assertUnauthorized();
        $this->withToken($pirateToken)->getJson('/api/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.email_verified', true);

        // Le compte Facebook du pirate ne connecte plus personne
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->facebookLogin(['id' => 'facebook-du-pirate', 'email' => 'pirate@example.com',])
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_required');
    }

    public function test_the_take_over_also_removes_a_google_account_linked_before(): void
    {
        // Celui qui a créé le compte y a lié son propre compte Google : sans la reprise, il interdirait à la personne d'y
        // lier le sien (un compte par fournisseur)
        $user = User::factory()->unverified()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($user, SocialProvider::Google, 'google-du-pirate', 'pirate@gmail.com');

        $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()),])->assertOk();

        $this->assertSame([self::GOOGLE_SUB,], $user->socialAccounts()->pluck('provider_user_id')->all());
        $this->assertNull($user->refresh()->password);
        $this->assertTrue($user->hasVerifiedEmail());

        // Le compte Google du pirate ne connecte plus personne
        $this->googleLogin(['sub' => 'google-du-pirate', 'email' => 'pirate@gmail.com',])
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_required')
            ->assertJsonPath('account_exists', false);
    }

    public function test_a_verified_account_keeps_its_other_google_account(): void
    {
        // Adresse vérifiée : rien n'est repris, et le compte Google déjà lié reste le seul (un compte par fournisseur)
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($user, SocialProvider::Google, 'autre-compte-google', 'autre@gmail.com');

        $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()),])
            ->assertConflict()
            ->assertJsonPath('code', SocialAuthException::PROVIDER_ALREADY_LINKED);

        $this->assertSame(['autre-compte-google',], $user->socialAccounts()->pluck('provider_user_id')->all());
        $this->assertNotNull($user->refresh()->password);
    }

    public function test_a_password_chosen_by_the_link_of_the_mail_survives_the_link_by_google_alone(): void
    {
        // Compte à l'adresse jamais vérifiée : sa personne choisit un mot de passe par « Mot de passe oublié » (le lien du mail
        // prouve qu'elle tient la boîte), puis arrive par Google. Rien n'est repris : son mot de passe et sa session restent
        $user = User::factory()->unverified()->create(['mail' => 'hanta@gmail.com',]);

        $this->postJson('/api/password/reset', [
            'mail'                  => 'hanta@gmail.com',
            'token'                 => Password::broker()->createToken($user),
            'password'              => 'Nouveau-Chant7',
            'password_confirmation' => 'Nouveau-Chant7',
        ])->assertOk();
        $session = $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => 'Nouveau-Chant7',])->assertOk()->json('token');

        $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()),])->assertOk();

        $this->postJson('/api/auth/login', ['mail' => 'hanta@gmail.com', 'password' => 'Nouveau-Chant7',])->assertOk();
        $this->withToken($session)->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $user->uuid);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function identitiesThatNeedThePassword(): array
    {
        return [
            'Facebook'                       => ['facebook', [],],
            'Facebook, adresse Gmail'        => ['facebook', ['email' => 'hanta@gmail.com',],],
            'Google, autre adresse'          => ['google', ['email' => 'hery@yahoo.fr',],],
            'Google, adresse non vérifiée'   => ['google', ['email' => 'hanta@gmail.com', 'email_verified' => false,],],
        ];
    }

    /**
     * @param  array<string, mixed>  $identity
     */
    #[DataProvider('identitiesThatNeedThePassword')]
    public function test_an_identity_the_provider_does_not_vouch_for_is_never_linked_without_the_password(string $provider, array $identity): void
    {
        $address = $identity['email'] ?? 'hery@yahoo.fr';
        $user = User::factory()->create(['mail' => $address,]);
        $ticket = $this->ticketOf($provider === 'google' ? $this->googleLogin($identity) : $this->facebookLogin($identity));

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Saisissez l\'adresse et le mot de passe de votre compte Kantica pour le lier.',
                'code'    => SocialAuthException::PASSWORD_REQUIRED,
            ]);

        $this->assertDatabaseCount('user_social_accounts', 0);
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();

        // Avec le mot de passe du compte, elle l'est
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => $address, 'password' => 'password',])->assertOk();
        $this->assertSame([$provider,], $user->socialAccounts()->pluck('provider')->map->value->all());
    }

    public function test_an_identity_without_account_at_its_address_is_not_linked_without_the_password(): void
    {
        // Google fait foi pour l'adresse, mais aucun compte ne la porte : il n'y a rien à confirmer
        User::factory()->create(['mail' => 'autre@example.com',]);

        $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()),])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::PASSWORD_REQUIRED);

        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_an_identity_is_linked_with_the_address_and_the_password_of_the_account(): void
    {
        $user = User::factory()->unverified()->create(['mail' => 'hery@yahoo.fr',]);
        $password = $user->password;
        $user->createToken('telephone');
        $ticket = $this->ticketOf($this->facebookLogin());

        $token = $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertOk()
            ->json('token');

        $user->refresh();

        $this->assertDatabaseHas('user_social_accounts', ['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => self::FACEBOOK_ID,]);
        // Le mot de passe a prouvé le compte : rien n'est retiré. Facebook ne fait pas foi : l'adresse reste à vérifier
        $this->assertSame($password, $user->password);
        $this->assertSame(2, $user->tokens()->count());
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo(
            $user,
            SocialAccountLinkedNotification::class,
            fn (SocialAccountLinkedNotification $notification) => $notification->provider === SocialProvider::Facebook
                && $notification->email === 'hery@yahoo.fr',
        );

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $user->uuid);
    }

    public function test_the_account_is_found_whatever_the_case_of_the_typed_address(): void
    {
        // Le compte a été créé avec des majuscules (l'inscription garde la casse saisie), Facebook rend l'adresse en
        // minuscules : l'écran annonce un compte à cette adresse et la propose telle que Facebook la donne (revue du front)
        $user = User::factory()->create(['mail' => 'Hery@Yahoo.fr',]);
        $response = $this->facebookLogin()->assertJsonPath('account_exists', true);

        $token = $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($response), 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertOk()
            ->json('token');

        $this->assertDatabaseHas('user_social_accounts', ['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => self::FACEBOOK_ID,]);
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.uuid', $user->uuid);
    }

    public function test_between_two_accounts_that_differ_by_case_the_exact_address_chooses(): void
    {
        // L'inscription ne refuse que l'adresse exacte : deux comptes peuvent ne différer que par la casse
        $older = User::factory()->create(['mail' => 'Hery@yahoo.fr', 'password' => Hash::make('Ancien-1'),]);
        $newer = User::factory()->create(['mail' => 'hery@yahoo.fr', 'password' => Hash::make('Recent-2'),]);

        // L'adresse exacte désigne son compte, même plus récent, et seul son mot de passe le prouve
        $ticket = $this->ticketOf($this->facebookLogin());
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'Ancien-1',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'Adresse email ou mot de passe incorrect.',]);
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'Recent-2',])->assertOk();

        $this->assertSame(0, $older->socialAccounts()->count());
        $this->assertSame(1, $newer->socialAccounts()->count());

        // Dans une casse qu'aucun des deux ne porte : le plus ancien, comme au retour du fournisseur
        $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->googleLogin()),
            'mail'     => 'HERY@YAHOO.FR',
            'password' => 'Ancien-1',
        ])->assertOk();

        $this->assertSame(1, $older->socialAccounts()->count());
        $this->assertSame(1, $newer->socialAccounts()->count());
    }

    public function test_the_password_and_google_together_verify_the_address_and_remove_nothing(): void
    {
        $user = User::factory()->unverified()->create(['mail' => 'hanta@gmail.com',]);
        $password = $user->password;
        $user->createToken('telephone');
        $this->linkAccount($user, SocialProvider::Facebook);

        $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->googleLogin()),
            'mail'     => 'hanta@gmail.com',
            'password' => 'password',
        ])->assertOk();

        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($password, $user->password);
        $this->assertSame(2, $user->tokens()->count());
        $this->assertSame(2, $user->socialAccounts()->count());
    }

    public function test_an_identity_can_be_linked_to_another_account_than_the_one_of_its_address(): void
    {
        // La personne a un compte Kantica sous une autre adresse que celle de son compte Google
        $user = User::factory()->unverified()->create(['mail' => 'hanta@chorale.example',]);

        $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->googleLogin()),
            'mail'     => 'hanta@chorale.example',
            'password' => 'password',
        ])->assertOk();

        $this->assertSame(1, $user->socialAccounts()->count());
        // Google ne fait pas foi pour l'adresse de ce compte : elle reste à vérifier
        $this->assertNull($user->refresh()->email_verified_at);
    }

    public function test_a_pending_account_is_linked_and_stays_pending(): void
    {
        $user = User::factory()->pending()->create(['mail' => 'hery@yahoo.fr',]);

        $token = $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->facebookLogin()),
            'mail'     => 'hery@yahoo.fr',
            'password' => 'password',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.status', UserStatus::Pending->value);
        $this->assertSame(UserStatus::Pending, $user->refresh()->status);
    }

    public function test_wrong_credentials_are_refused_and_five_of_them_destroy_the_ticket(): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        $attempts = [
            ['mail' => 'hery@yahoo.fr', 'password' => 'mauvais',],
            ['mail' => 'inconnu@example.com', 'password' => 'password',],
            // Adresse dans une autre casse : le même compte, et le mot de passe reste la preuve
            ['mail' => 'HERY@yahoo.fr', 'password' => 'mauvais',],
            ['mail' => 'hery@yahoo.fr', 'password' => 'Password',],
        ];

        foreach ($attempts as $credentials) {
            $this->postJson('/api/auth/social/link', ['ticket' => $ticket, ...$credentials,])
                ->assertUnprocessable()
                ->assertExactJson([
                    'message' => 'Adresse email ou mot de passe incorrect.',
                    'errors'  => ['password' => ['Adresse email ou mot de passe incorrect.',],],
                ]);
        }

        // Cinquième essai manqué : le ticket est détruit
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'mauvais',])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Trop d\'essais : recommencez la connexion.', 'code' => SocialAuthException::TICKET_INVALID,]);

        // Même le bon mot de passe n'y fait plus rien
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Cette demande a expiré : recommencez la connexion.', 'code' => SocialAuthException::TICKET_INVALID,]);

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();
    }

    public function test_a_right_password_after_wrong_ones_links_the_account(): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'mauvais',])
                ->assertUnprocessable();
        }

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();

        $this->assertSame(1, $user->socialAccounts()->count());
    }

    // ── Mots de passe faux comptés par adresse (revue de la PR) ─────────

    public function test_ten_wrong_passwords_make_an_address_wait_whatever_the_ticket(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);

        // Deux tickets, cinq mots de passe faux chacun : chaque ticket est détruit, l'adresse garde le compte
        $this->failLinkTenTimes('hery@yahoo.fr');

        // Troisième ticket, tout neuf, et le bon mot de passe : l'adresse attend la fin des quinze minutes
        $ticket = $this->ticketOf($this->facebookLogin());

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '778')
            ->assertExactJson([
                'message' => 'Trop de mots de passe faux pour cette adresse : réessayez dans 13 minutes. En attendant, '
                    .'connectez-vous à Kantica avec votre mot de passe (ou « Mot de passe oublié »), puis liez votre compte '
                    .'Facebook depuis « Comptes liés », dans votre profil.',
                'code' => SocialAuthException::TOO_MANY_ATTEMPTS,
            ]);

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();

        // Le délai passé, le même ticket sert : le refus ne l'a ni compté ni détruit
        $this->travel(779)->seconds();

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();
        $this->assertSame(1, $user->socialAccounts()->count());
    }

    public function test_an_address_that_waits_leaves_the_ticket_to_another_account(): void
    {
        $this->freezeSecond();
        $target = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $other = User::factory()->create(['mail' => 'autre@example.com',]);

        $this->failLinkTenTimes('hery@yahoo.fr');
        $ticket = $this->ticketOf($this->facebookLogin());

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'mauvais',])
            ->assertTooManyRequests();

        // Le compteur est celui de l'adresse visée, pas celui de la personne : un autre compte se lie
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'autre@example.com', 'password' => 'password',])->assertOk();

        $this->assertSame(0, $target->socialAccounts()->count());
        $this->assertSame(1, $other->socialAccounts()->count());
    }

    public function test_wrong_passwords_are_counted_the_same_for_an_address_without_account(): void
    {
        $this->freezeSecond();

        $this->failLinkTenTimes('inconnu@example.com');

        // Même refus que pour une adresse qui a un compte : il ne dit pas si elle en a un
        $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->facebookLogin()),
            'mail'     => 'inconnu@example.com',
            'password' => 'password',
        ])->assertTooManyRequests()->assertJsonPath('code', SocialAuthException::TOO_MANY_ATTEMPTS);
    }

    public function test_changing_the_case_of_an_address_gives_no_more_attempts(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);

        // Dix mots de passe faux pour l'adresse écrite dans une autre casse : c'est la même adresse qui attend
        $this->failLinkTenTimes('HERY@Yahoo.fr');

        $this->postJson('/api/auth/social/link', [
            'ticket'   => $this->ticketOf($this->facebookLogin()),
            'mail'     => 'hery@yahoo.fr',
            'password' => 'password',
        ])->assertTooManyRequests()->assertJsonPath('code', SocialAuthException::TOO_MANY_ATTEMPTS);

        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_the_right_password_clears_the_count_of_its_address(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);

        // Neuf mots de passe faux, puis le bon : le compte Facebook est lié
        $this->failLink($this->ticketOf($this->facebookLogin()), 'hery@yahoo.fr', 5);
        $this->travel(61)->seconds();
        $ticket = $this->ticketOf($this->facebookLogin());
        $this->failLink($ticket, 'hery@yahoo.fr', 4);
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();
        $this->travel(61)->seconds();

        // Neuf autres dans le même quart d'heure, avec un compte Google : sans remise à zéro, l'adresse attendrait
        $this->failLink($this->ticketOf($this->googleLogin()), 'hery@yahoo.fr', 5);
        $this->travel(61)->seconds();
        $ticket = $this->ticketOf($this->googleLogin());
        $this->failLink($ticket, 'hery@yahoo.fr', 4);
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();

        $this->assertSame(2, $user->socialAccounts()->count());
    }

    public function test_the_count_of_an_address_lasts_fifteen_minutes(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);

        // Neuf mots de passe faux, puis un dixième un quart d'heure après le premier : le compte a recommencé à un
        $this->failLink($this->ticketOf($this->facebookLogin()), 'hery@yahoo.fr', 5);
        $this->travel(61)->seconds();
        $this->failLink($this->ticketOf($this->facebookLogin()), 'hery@yahoo.fr', 4);
        $this->travel(840)->seconds();
        $ticket = $this->ticketOf($this->facebookLogin());
        $this->failLink($ticket, 'hery@yahoo.fr', 1);

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();
        $this->assertSame(1, $user->socialAccounts()->count());
    }

    public function test_a_password_is_hashed_whether_or_not_an_account_can_be_proved_by_it(): void
    {
        User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        User::factory()->create(['mail' => 'hanta@gmail.com', 'password' => null,]);
        $ticket = $this->ticketOf($this->facebookLogin());
        $hasher = $this->countHashes();

        // Compte avec mot de passe, adresse sans compte, compte sans mot de passe (créé par un fournisseur) : un hachage à
        // chaque fois, pour que la durée de la réponse ne dise pas lequel des trois c'est
        foreach (['hery@yahoo.fr' => ['check',], 'inconnu@example.com' => ['make',], 'hanta@gmail.com' => ['make',],] as $mail => $calls) {
            $hasher->calls = [];

            $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => $mail, 'password' => 'mauvais',])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['password' => 'Adresse email ou mot de passe incorrect.',]);

            $this->assertSame($calls, $hasher->calls, $mail);
        }
    }

    public function test_an_account_without_password_is_not_linked_by_a_password(): void
    {
        // Compte créé par Google, sans mot de passe : aucun mot de passe ne le prouve
        $user = User::factory()->create(['mail' => 'hanta@gmail.com', 'password' => null,]);
        $this->linkAccount($user, SocialProvider::Google);

        foreach (['password', 'null', '0',] as $password) {
            $this->postJson('/api/auth/social/link', [
                'ticket'   => $this->ticketOf($this->facebookLogin()),
                'mail'     => 'hanta@gmail.com',
                'password' => $password,
            ])->assertUnprocessable()->assertJsonValidationErrors(['password',]);
        }

        $this->assertSame(1, $user->socialAccounts()->count());
    }

    public function test_an_identity_linked_to_another_account_is_never_moved(): void
    {
        $owner = User::factory()->create(['mail' => 'proprietaire@example.com',]);
        $other = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());
        // L'identité est liée entre-temps à un autre compte
        $this->linkAccount($owner, SocialProvider::Facebook);

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Ce compte Facebook est déjà lié à un autre compte Kantica.',
                'code'    => SocialAuthException::IDENTITY_ALREADY_LINKED,
            ]);

        $this->assertSame(1, $owner->socialAccounts()->count());
        $this->assertSame(0, $other->socialAccounts()->count());
        $this->assertSame(0, $other->tokens()->count());
        Notification::assertNothingSent();
    }

    public function test_an_account_has_one_linked_account_per_provider(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($user, SocialProvider::Google, 'un-autre-compte-google', 'ancien@gmail.com');

        foreach ([[], ['mail' => 'hanta@gmail.com', 'password' => 'password',],] as $credentials) {
            $this->postJson('/api/auth/social/link', ['ticket' => $this->ticketOf($this->googleLogin()), ...$credentials,])
                ->assertStatus(409)
                ->assertExactJson([
                    'message' => 'Un autre compte Google est déjà lié à ce compte Kantica : déliez-le d\'abord.',
                    'code'    => SocialAuthException::PROVIDER_ALREADY_LINKED,
                ]);
        }

        $this->assertSame(['un-autre-compte-google',], $user->socialAccounts()->pluck('provider_user_id')->all());
        Notification::assertNothingSent();
    }

    // ── Preuve relue compte verrouillé, ticket qui ne sert qu'une fois (revue de la PR) ──

    public function test_a_password_changed_while_the_link_waits_for_the_account_links_nothing(): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $user->createToken('telephone');
        $ticket = $this->ticketOf($this->facebookLogin());

        // Le mot de passe saisi est le bon quand il est vérifié ; le titulaire du compte en choisit un nouveau (« Mot de passe
        // oublié ») avant que le compte soit verrouillé : celui qui ne connaît que l'ancien n'y lie plus rien
        $this->whileWaitingForTheAccount(
            fn () => (new UserRepository)->resetPassword($user->fresh(), Hash::make('Nouveau-Mot-2026')),
        );

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Adresse email ou mot de passe incorrect.');

        // Rien de lié, aucune session ouverte : il ne reste que le jeton d'avant
        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(['telephone',], $user->tokens()->pluck('name')->all());
        Notification::assertNothingSent();

        // Le ticket reste valable : une fois le nouveau mot de passe choisi, il lie le compte
        (new UserRepository)->resetPassword($user->fresh(), Hash::make('Nouveau-Mot-2026'));

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable();
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'Nouveau-Mot-2026',])
            ->assertOk();
        $this->assertSame(1, $user->socialAccounts()->count());
    }

    public function test_an_account_taken_over_while_the_link_waits_keeps_out_the_one_who_created_it(): void
    {
        // Quelqu'un a créé le compte avec l'adresse d'un autre, et tente d'y lier son compte Facebook par le mot de passe
        // qu'il a choisi, au moment où le titulaire de l'adresse reprend le compte par Google
        $user = User::factory()->unverified()->create(['mail' => 'hanta@gmail.com',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        $this->whileWaitingForTheAccount(fn () => (new UserRepository)->takeOverUnverified($user->fresh()));

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hanta@gmail.com', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Adresse email ou mot de passe incorrect.');

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();
    }

    public function test_a_link_withdrawn_before_the_session_opens_gives_no_token(): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        // Le compte est lié (premier verrou) ; un nouveau mot de passe le délie avant que la session soit ouverte (second)
        $this->whileWaitingForTheAccount(
            fn () => (new UserRepository)->resetPassword($user->fresh(), Hash::make('Nouveau-Mot-2026')),
            at: 2,
        );

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande a expiré : recommencez la connexion.',
                'code'    => SocialAuthException::TICKET_INVALID,
            ]);

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());

        // Le ticket a servi : la personne repasse par Facebook
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'Nouveau-Mot-2026',])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);
    }

    public function test_a_ticket_opens_only_one_session(): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        // Deux demandes arrivent ensemble avec le même ticket : l'autre lie le compte et consomme le ticket pendant que
        // celle-ci, qui a déjà lu le ticket et vérifié le mot de passe, attend le compte
        $this->whileWaitingForTheAccount(function () use ($user, $ticket) {
            $this->linkAccount($user, SocialProvider::Facebook);
            $this->assertTrue(app(SocialTicketStore::class)->consume($ticket));
        });

        // Le compte est lié, par l'autre demande : le refus le dit, au lieu d'une demande « expirée » (troisième revue)
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Cette demande a déjà servi : votre compte Facebook est lié à votre compte Kantica. Connectez-vous '
                    .'avec Facebook.',
                'code'    => SocialAuthException::TICKET_INVALID,
            ]);

        $this->assertSame(1, $user->socialAccounts()->count());
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();
    }

    public function test_a_ticket_still_serves_after_a_refused_link_and_no_more_once_an_account_is_linked(): void
    {
        // Le compte de l'adresse a déjà un autre compte Google : refus, qui ne consomme pas le ticket
        $taken = User::factory()->create(['mail' => 'hanta@gmail.com',]);
        $this->linkAccount($taken, SocialProvider::Google, 'un-autre-compte-google', 'ancien@gmail.com');
        $other = User::factory()->create(['mail' => 'autre@example.com',]);
        $ticket = $this->ticketOf($this->googleLogin());

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket,])
            ->assertStatus(409)
            ->assertJsonPath('code', SocialAuthException::PROVIDER_ALREADY_LINKED);

        // La personne lie un autre compte Kantica, par son mot de passe, sans repasser par Google
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'autre@example.com', 'password' => 'password',])
            ->assertOk();
        $this->assertSame(1, $other->socialAccounts()->count());

        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'autre@example.com', 'password' => 'password',])
            ->assertUnprocessable()
            ->assertJsonPath('code', SocialAuthException::TICKET_INVALID);
        $this->assertSame(1, $other->tokens()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, string>}>
     */
    public static function invalidLinks(): array
    {
        return [
            'adresse sans mot de passe' => [['mail' => 'hery@yahoo.fr',], ['password' => 'Le mot de passe est obligatoire.',],],
            'mot de passe sans adresse' => [['password' => 'password',], ['mail' => 'L\'adresse email est obligatoire.',],],
            'adresse mal formée'        => [['mail' => 'pas-une-adresse', 'password' => 'password',], ['mail' => 'L\'adresse email n\'est pas valide.',],],
            'adresse en liste'          => [['mail' => ['hery@yahoo.fr',], 'password' => 'password',], ['mail' => 'L\'adresse email n\'est pas valide.',],],
            'adresse trop longue'       => [['mail' => str_repeat('a', 250).'@example.com', 'password' => 'password',], ['mail' => 'L\'adresse email ne doit pas dépasser 255 caractères.',],],
            'mot de passe en liste'     => [['mail' => 'hery@yahoo.fr', 'password' => ['password',],], ['password' => 'Le mot de passe doit être un texte.',],],
            'mot de passe trop long'    => [['mail' => 'hery@yahoo.fr', 'password' => str_repeat('a', 256),], ['password' => 'Le mot de passe ne doit pas dépasser 255 caractères.',],],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, string>  $errors
     */
    #[DataProvider('invalidLinks')]
    public function test_incomplete_credentials_are_refused_and_do_not_count_as_an_attempt(array $credentials, array $errors): void
    {
        $user = User::factory()->create(['mail' => 'hery@yahoo.fr',]);
        $ticket = $this->ticketOf($this->facebookLogin());

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/social/link', ['ticket' => $ticket, ...$credentials,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errors);
        }

        // Le ticket sert toujours
        $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => 'hery@yahoo.fr', 'password' => 'password',])->assertOk();
        $this->assertSame(1, $user->socialAccounts()->count());
    }

    // ── Limites d'appels ────────────────────────────────────────────────

    public function test_each_route_has_its_own_rate_limit(): void
    {
        // Saisies refusées par la validation : rapides, et comptées comme les autres
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/social/register', [])->assertUnprocessable();
        }

        $this->postJson('/api/auth/social/register', [])->assertTooManyRequests();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/social/link', [])->assertUnprocessable();
        }

        $this->postJson('/api/auth/social/link', [])->assertTooManyRequests();

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/auth/google/callback', [])->assertUnprocessable();
        }

        $this->postJson('/api/auth/google/callback', [])->assertTooManyRequests();

        // Les autres routes publiques gardent leur compteur
        $this->postJson('/api/auth/google/redirect')->assertOk();
        $this->postJson('/api/register', [])->assertUnprocessable();
        $this->getJson('/api/auth/providers')->assertOk();
    }

    // ── Outils ──────────────────────────────────────────────────────────

    // Mots de passe refusés pour une adresse, avec un même ticket (cinq au plus : le cinquième le détruit)
    private function failLink(string $ticket, string $mail, int $times, string $password = 'mauvais'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->postJson('/api/auth/social/link', ['ticket' => $ticket, 'mail' => $mail, 'password' => $password,])
                ->assertUnprocessable();
        }
    }

    // Dix mots de passe refusés pour une adresse, en deux tickets. Une minute passe après chacun : la limite d'appels de la
    // route (dix par minute, par adresse IP) n'est pas celle que ces tests regardent
    private function failLinkTenTimes(string $mail, string $password = 'mauvais'): void
    {
        for ($round = 0; $round < 2; $round++) {
            $this->failLink($this->ticketOf($this->facebookLogin()), $mail, 5, $password);
            $this->travel(61)->seconds();
        }
    }

    // Remplace le hacheur par un témoin qui note chaque hachage (`make`) et chaque comparaison (`check`), puis les laisse
    // faire. Les comptes sont créés avant : leur fabrique hache aussi
    private function countHashes(): object
    {
        $hasher = new class(Hash::getFacadeRoot()) implements Hasher
        {
            /** @var list<string> */
            public array $calls = [];

            public function __construct(private readonly HashManager $hasher) {}

            public function info($hashedValue): array
            {
                return $this->hasher->info($hashedValue);
            }

            public function make(#[\SensitiveParameter] $value, array $options = []): string
            {
                $this->calls[] = 'make';

                return $this->hasher->make($value, $options);
            }

            public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
            {
                $this->calls[] = 'check';

                return $this->hasher->check($value, $hashedValue, $options);
            }

            public function needsRehash($hashedValue, array $options = []): bool
            {
                return $this->hasher->needsRehash($hashedValue, $options);
            }

            /**
             * @param  array<int, mixed>  $arguments
             */
            public function __call(string $method, array $arguments): mixed
            {
                return $this->hasher->{$method}(...$arguments);
            }
        };

        Hash::swap($hasher);

        return $hasher;
    }
}
