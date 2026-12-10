<?php

namespace Tests\Feature\Auth\Concerns;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Repositories\UserRepository;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;

/**
 * Faux Google et faux Facebook des tests de KAN-2 : leurs clés, et leurs réponses simulées par `Http::fake`. Les trois
 * adresses appelées par le back sont simulées une fois ; chaque test règle ensuite ce qu'elles répondent.
 */
trait FakesSocialProviders
{
    protected const string FRONT_URL = 'https://kantica.example';

    protected const string GOOGLE_CLIENT_ID = '407408718192.apps.googleusercontent.com';

    protected const string GOOGLE_CLIENT_SECRET = 'secret-du-client-google';

    protected const string GOOGLE_SUB = '110169484474386276334';

    protected const string FACEBOOK_APP_ID = '1234567890123456';

    protected const string FACEBOOK_APP_SECRET = 'secret-de-l-application-facebook';

    protected const string FACEBOOK_ID = '10226489123456789';

    protected const string FACEBOOK_ACCESS_TOKEN = 'jeton-d-acces-facebook';

    /** @var array{0: mixed, 1: int} réponse du point d'accès jeton de Google */
    private array $googleToken = [['error' => 'invalid_grant',], 400,];

    /** @var array{0: mixed, 1: int} réponse de l'échange du code chez Facebook */
    private array $facebookToken = [['access_token' => self::FACEBOOK_ACCESS_TOKEN, 'token_type' => 'bearer', 'expires_in' => 5183944,], 200,];

    /** @var array{0: mixed, 1: int} réponse de `/me` chez Facebook */
    private array $facebookProfile = [['error' => ['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'code' => 190,],], 400,];

    /** @var list<string> fournisseurs qui ne répondent pas (délai dépassé) */
    private array $providersDown = [];

    protected function setUpSocialProviders(): void
    {
        config([
            'kantica.front_url'               => self::FRONT_URL,
            'services.google.client_id'       => self::GOOGLE_CLIENT_ID,
            'services.google.client_secret'   => self::GOOGLE_CLIENT_SECRET,
            'services.facebook.client_id'     => self::FACEBOOK_APP_ID,
            'services.facebook.client_secret' => self::FACEBOOK_APP_SECRET,
            'services.facebook.graph_version' => 'v27.0',
            'services.facebook.pkce'          => false,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => fn () => $this->providerResponse('google', $this->googleToken),
            'https://graph.facebook.com/v27.0/oauth/access_token' => fn () => $this->providerResponse('facebook', $this->facebookToken),
            'https://graph.facebook.com/v27.0/me*' => fn () => $this->providerResponse('facebook', $this->facebookProfile),
        ]);
    }

    /**
     * @param  array{0: mixed, 1: int}  $response
     */
    private function providerResponse(string $provider, array $response): mixed
    {
        if (in_array($provider, $this->providersDown, true)) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response($response[0], $response[1]);
    }

    protected function disableProvider(SocialProvider $provider): void
    {
        config(["services.{$provider->value}.client_id" => null, "services.{$provider->value}.client_secret" => null,]);
    }

    protected function providerIsDown(SocialProvider $provider): void
    {
        $this->providersDown[] = $provider->value;
    }

    /**
     * Demande le départ vers le fournisseur (connexion) et rend l'adresse, le `state` et les paramètres de l'adresse.
     *
     * @param  array<string, mixed>  $body
     * @return array{url: string, state: string, query: array<string, string>}
     */
    protected function startLogin(SocialProvider $provider, array $body = []): array
    {
        return $this->redirectParts($this->postJson("/api/auth/{$provider->value}/redirect", $body)->assertOk());
    }

    /**
     * Même chose depuis « Comptes liés », pour le compte connecté.
     *
     * @return array{url: string, state: string, query: array<string, string>}
     */
    protected function startLink(SocialProvider $provider): array
    {
        return $this->redirectParts($this->postJson("/api/me/social-accounts/{$provider->value}/redirect")->assertOk());
    }

    /**
     * @return array{url: string, state: string, query: array<string, string>}
     */
    private function redirectParts(TestResponse $response): array
    {
        $response->assertJsonStructure(['url', 'state',]);
        parse_str((string) parse_url($response->json('url'), PHP_URL_QUERY), $query);

        return ['url' => $response->json('url'), 'state' => $response->json('state'), 'query' => $query,];
    }

    /**
     * Affirmations d'un jeton d'identité de Google valable pour la demande du nonce donné.
     *
     * @param  array<string, mixed>  $claims  valeurs changées ; une valeur `null` retire l'affirmation
     * @return array<string, mixed>
     */
    protected function googleClaims(string $nonce, array $claims = []): array
    {
        return array_filter([
            'iss'            => 'https://accounts.google.com',
            'azp'            => self::GOOGLE_CLIENT_ID,
            'aud'            => self::GOOGLE_CLIENT_ID,
            'sub'            => self::GOOGLE_SUB,
            'email'          => 'hanta@gmail.com',
            'email_verified' => true,
            'name'           => 'Hanta Rasoa Rakoto',
            'given_name'     => 'Hanta Rasoa',
            'family_name'    => 'Rakoto',
            'picture'        => 'https://lh3.googleusercontent.com/a/photo',
            'iat'            => now()->getTimestamp(),
            'exp'            => now()->addHour()->getTimestamp(),
            'nonce'          => $nonce,
            ...$claims,
        ], fn (mixed $value) => $value !== null);
    }

    // Jeton d'identité tel que Google le rend : trois parties en base64url. La signature n'est pas contrôlée par le back (le
    // jeton est reçu de Google en HTTPS, en réponse au secret du client)
    protected function googleIdToken(array $claims): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');

        return $encode(['alg' => 'RS256', 'kid' => 'cle-de-test', 'typ' => 'JWT',]).'.'.$encode($claims).'.signature';
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    protected function googleReturns(string $nonce, array $claims = []): void
    {
        $this->googleToken = [
            [
                'access_token' => 'jeton-d-acces-google',
                'expires_in'   => 3599,
                'scope'        => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile',
                'token_type'   => 'Bearer',
                'id_token'     => $this->googleIdToken($this->googleClaims($nonce, $claims)),
            ],
            200,
        ];
    }

    protected function googleAnswers(mixed $body, int $status = 200): void
    {
        $this->googleToken = [$body, $status,];
    }

    /**
     * @param  array<string, mixed>  $profile  valeurs changées ; une valeur `null` retire le champ
     */
    protected function facebookReturns(array $profile = []): void
    {
        $this->facebookProfile = [
            array_filter([
                'id'         => self::FACEBOOK_ID,
                'name'       => 'Hery Rabe',
                'first_name' => 'Hery',
                'last_name'  => 'Rabe',
                'email'      => 'hery@yahoo.fr',
                ...$profile,
            ], fn (mixed $value) => $value !== null),
            200,
        ];
    }

    protected function facebookTokenAnswers(mixed $body, int $status = 200): void
    {
        $this->facebookToken = [$body, $status,];
    }

    protected function facebookProfileAnswers(mixed $body, int $status = 200): void
    {
        $this->facebookProfile = [$body, $status,];
    }

    /**
     * Connexion par Google, du départ au retour : la réponse de `POST /api/auth/google/callback`.
     *
     * @param  array<string, mixed>  $claims
     */
    protected function googleLogin(array $claims = []): TestResponse
    {
        $start = $this->startLogin(SocialProvider::Google);
        $this->googleReturns($start['query']['nonce'], $claims);

        return $this->postJson('/api/auth/google/callback', ['code' => 'code-google', 'state' => $start['state'],]);
    }

    /**
     * Connexion par Facebook, du départ au retour.
     *
     * @param  array<string, mixed>  $profile
     */
    protected function facebookLogin(array $profile = []): TestResponse
    {
        $start = $this->startLogin(SocialProvider::Facebook);
        $this->facebookReturns($profile);

        return $this->postJson('/api/auth/facebook/callback', ['code' => 'code-facebook', 'state' => $start['state'],]);
    }

    // Ticket d'une identité en attente : celui que rend le retour du fournisseur quand aucun compte ne lui est lié
    protected function ticketOf(TestResponse $response): string
    {
        return $response->assertOk()->assertJsonPath('status', 'confirmation_required')->json('ticket');
    }

    /**
     * Course simulée : `$meanwhile` passe juste avant que le compte soit verrouillé, comme le ferait une autre requête
     * validée pendant que celle du test attendait le verrou. Le verrou est la première lecture de chaque transaction qui
     * change les moyens de connexion d'un compte : ce qui est écrit juste avant est ce qu'elle trouve en l'obtenant.
     *
     * `$meanwhile` écrit par la connexion de la requête, donc dans sa transaction : quand la requête est refusée, ce qu'il a
     * écrit est annulé avec elle. Les tests vérifient ce que la requête a fait, pas ce qu'il reste de `$meanwhile`.
     *
     * @param  int  $at  la prise de verrou visée, dans l'ordre des requêtes du test (1 : la première)
     */
    protected function whileWaitingForTheAccount(Closure $meanwhile, int $at = 1): void
    {
        $users = new UserRepository;
        $locks = 0;

        $this->partialMock(UserRepository::class, function (MockInterface $mock) use ($users, $meanwhile, $at, &$locks) {
            $mock->shouldReceive('findForUpdate')->andReturnUsing(function (int $id) use ($users, $meanwhile, $at, &$locks) {
                if (++$locks === $at) {
                    $meanwhile();
                }

                return $users->findForUpdate($id);
            });
        });
    }

    protected function linkAccount(User $user, SocialProvider $provider, ?string $providerUserId = null, ?string $email = null): UserSocialAccount
    {
        return UserSocialAccount::create([
            'user_id'          => $user->id,
            'provider'         => $provider,
            'provider_user_id' => $providerUserId ?? ($provider === SocialProvider::Google ? self::GOOGLE_SUB : self::FACEBOOK_ID),
            'email'            => $email ?? ($provider === SocialProvider::Google ? 'hanta@gmail.com' : 'hery@yahoo.fr'),
            'name'             => $provider === SocialProvider::Google ? 'Hanta Rasoa Rakoto' : 'Hery Rabe',
        ]);
    }
}
