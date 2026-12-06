<?php

namespace App\Services\Social;

use App\DTOs\Auth\SocialIdentityDTO;
use App\DTOs\Auth\SocialStateDTO;
use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Services\Social\Concerns\ReadsProviderValues;
use App\Support\Pkce;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client de Facebook (KAN-2) : Facebook Login, flux manuel « code d'autorisation ».
 *
 * - Demande : permissions `public_profile` et `email`, `state` ; `auth_type=rerequest` redemande l'adresse quand la personne
 *   l'a refusée.
 * - Échange : le code et le secret de l'application contre un jeton d'accès, en POST (le secret n'est dans aucune adresse).
 * - Identité : `/me`, avec la preuve `appsecret_proof` (HMAC-SHA256 du jeton par le secret de l'application) : Facebook
 *   refuse alors un jeton qui ne vient pas de cette application.
 * - Adresse : absente si le compte n'en a pas ou si la personne la refuse. Facebook ne dit pas si elle a été vérifiée : il
 *   ne fait jamais foi pour elle.
 * - PKCE : Meta ne le documente que pour sa variante OpenID Connect ; il n'est envoyé que si `services.facebook.pkce` est
 *   vrai. Sans lui, la demande reste protégée par le `state`, le secret de l'application et l'adresse de retour exacte.
 *
 * Ni le code, ni le jeton, ni le secret ne sont journalisés : l'adresse de `/me` porte le jeton, aucun message d'erreur du
 * client HTTP (qui la cite) n'est donc recopié.
 */
class FacebookClient implements SocialProviderClient
{
    use ReadsProviderValues;

    private const int TIMEOUT = 10;

    private const int CONNECT_TIMEOUT = 5;

    public function authorizationUrl(SocialStateDTO $state, bool $rerequest): string
    {
        $query = [
            'client_id'     => config('services.facebook.client_id'),
            'redirect_uri'  => $state->redirectUri,
            'response_type' => 'code',
            'scope'         => 'public_profile,email',
            'state'         => $state->value,
        ];

        if ($rerequest) {
            $query['auth_type'] = 'rerequest';
        }

        if ($this->usesPkce()) {
            $query['code_challenge'] = Pkce::challenge($state->codeVerifier);
            $query['code_challenge_method'] = 'S256';
        }

        return 'https://www.facebook.com/'.$this->version().'/dialog/oauth?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function identity(#[\SensitiveParameter] string $code, SocialStateDTO $state): SocialIdentityDTO
    {
        $profile = $this->profile($this->accessToken($code, $state));
        $id = $profile['id'] ?? null;

        if ((!is_string($id) && !is_int($id)) || (string) $id === '' || mb_strlen((string) $id) > 255) {
            throw $this->failed('profil sans identifiant');
        }

        return new SocialIdentityDTO(
            provider: SocialProvider::Facebook,
            providerUserId: (string) $id,
            email: $this->email($profile['email'] ?? null),
            emailTrusted: false,
            name: $this->text($profile['name'] ?? null),
            firstName: $this->text($profile['first_name'] ?? null),
            lastName: $this->text($profile['last_name'] ?? null),
        );
    }

    private function accessToken(#[\SensitiveParameter] string $code, SocialStateDTO $state): string
    {
        $fields = [
            'client_id'     => config('services.facebook.client_id'),
            'client_secret' => config('services.facebook.client_secret'),
            'redirect_uri'  => $state->redirectUri,
            'code'          => $code,
        ];

        if ($this->usesPkce()) {
            $fields['code_verifier'] = $state->codeVerifier;
        }

        try {
            $response = $this->http()->asForm()->post($this->graphUrl('oauth/access_token'), $fields);
        } catch (ConnectionException) {
            throw $this->failed('pas de réponse à l\'échange du code');
        }

        $token = $response->successful() ? $response->json('access_token') : null;

        if (!is_string($token) || $token === '') {
            throw $this->failed('code refusé', $this->errorContext($response->status(), $response->json('error')));
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(#[\SensitiveParameter] string $accessToken): array
    {
        try {
            $response = $this->http()->get($this->graphUrl('me'), [
                'fields'          => 'id,name,first_name,last_name,email',
                'access_token'    => $accessToken,
                'appsecret_proof' => hash_hmac('sha256', $accessToken, (string) config('services.facebook.client_secret')),
            ]);
        } catch (ConnectionException) {
            throw $this->failed('pas de réponse à la lecture du profil');
        }

        $profile = $response->successful() ? $response->json() : null;

        if (!is_array($profile)) {
            throw $this->failed('profil refusé', $this->errorContext($response->status(), $response->json('error')));
        }

        return $profile;
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(self::TIMEOUT)->connectTimeout(self::CONNECT_TIMEOUT);
    }

    private function graphUrl(string $path): string
    {
        return 'https://graph.facebook.com/'.$this->version().'/'.$path;
    }

    private function version(): string
    {
        return (string) config('services.facebook.graph_version');
    }

    private function usesPkce(): bool
    {
        return (bool) config('services.facebook.pkce');
    }

    /**
     * Ce que l'API Graph dit d'un refus : son type et son code, sans le message (il peut citer la requête).
     *
     * @return array<string, mixed>
     */
    private function errorContext(int $status, mixed $error): array
    {
        return [
            'status' => $status,
            'type'   => is_array($error) ? $this->text($error['type'] ?? null) : null,
            'code'   => is_array($error) && is_int($error['code'] ?? null) ? $error['code'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failed(string $reason, array $context = []): SocialAuthException
    {
        Log::warning('Connexion par Facebook : '.$reason.'.', $context);

        return SocialAuthException::providerFailed(SocialProvider::Facebook);
    }
}
