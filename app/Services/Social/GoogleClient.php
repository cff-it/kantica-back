<?php

namespace App\Services\Social;

use App\DTOs\Auth\SocialIdentityDTO;
use App\DTOs\Auth\SocialStateDTO;
use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Services\Social\Concerns\ReadsProviderValues;
use App\Support\Pkce;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Client de Google (KAN-2) : OpenID Connect, flux « code d'autorisation » d'un client « Application Web ».
 *
 * - Demande : portées `openid email profile`, `state`, `nonce`, PKCE (S256), choix du compte toujours proposé.
 * - Échange : le code, le secret du client et le vérificateur PKCE contre un jeton d'identité (JWT).
 * - Identité : lue dans ce jeton. Reçu directement de Google, en HTTPS, en réponse à une requête qui porte le secret du
 *   client, il est tenu pour authentique sans contrôle de sa signature (guide OpenID Connect de Google) ; l'émetteur, le
 *   destinataire, l'expiration et le nonce sont contrôlés quand même.
 * - Adresse : Google ne fait foi que pour une adresse vérifiée qui est une adresse Gmail, ou celle d'un domaine Google
 *   Workspace (`hd`). Une autre adresse (compte Google créé avec une adresse d'un autre service) ne vaut pas preuve.
 *
 * Ni le code, ni le jeton, ni le secret ne sont journalisés.
 */
class GoogleClient implements SocialProviderClient
{
    use ReadsProviderValues;

    private const string AUTHORIZATION_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const array ISSUERS = ['https://accounts.google.com', 'accounts.google.com',];

    private const int TIMEOUT = 10;

    private const int CONNECT_TIMEOUT = 5;

    public function authorizationUrl(SocialStateDTO $state, bool $rerequest): string
    {
        return self::AUTHORIZATION_URL.'?'.http_build_query([
            'client_id'             => config('services.google.client_id'),
            'redirect_uri'          => $state->redirectUri,
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'state'                 => $state->value,
            'nonce'                 => $state->nonce,
            'code_challenge'        => Pkce::challenge($state->codeVerifier),
            'code_challenge_method' => 'S256',
            // Le choix du compte est toujours proposé : sur un appareil partagé, le compte Google déjà ouvert n'est pas pris
            // d'office
            'prompt'                => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function identity(#[\SensitiveParameter] string $code, SocialStateDTO $state): SocialIdentityDTO
    {
        $claims = $this->claims($this->idToken($code, $state), $state);

        $email = $this->email($claims['email'] ?? null);
        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $workspace = $this->text($claims['hd'] ?? null) !== null;

        return new SocialIdentityDTO(
            provider: SocialProvider::Google,
            providerUserId: $claims['sub'],
            email: $email,
            emailTrusted: $email !== null && $verified && ($workspace || Str::endsWith(Str::lower($email), '@gmail.com')),
            name: $this->text($claims['name'] ?? null),
            firstName: $this->text($claims['given_name'] ?? null),
            lastName: $this->text($claims['family_name'] ?? null),
        );
    }

    private function idToken(#[\SensitiveParameter] string $code, SocialStateDTO $state): string
    {
        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(self::TIMEOUT)
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->post(self::TOKEN_URL, [
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'client_id'     => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri'  => $state->redirectUri,
                    'code_verifier' => $state->codeVerifier,
                ]);
        } catch (ConnectionException) {
            throw $this->failed('pas de réponse à l\'échange du code');
        }

        $idToken = $response->successful() ? $response->json('id_token') : null;

        if (!is_string($idToken)) {
            throw $this->failed('code refusé', [
                'status'      => $response->status(),
                'error'       => $this->text($response->json('error')),
                'description' => $this->text($response->json('error_description')),
            ]);
        }

        return $idToken;
    }

    /**
     * Les affirmations du jeton d'identité, une fois contrôlés son émetteur, son destinataire (ce client), son expiration et
     * son nonce (celui de la demande), et la présence de l'identifiant du compte.
     *
     * @return array<string, mixed>
     */
    private function claims(#[\SensitiveParameter] string $idToken, SocialStateDTO $state): array
    {
        $parts = explode('.', $idToken);
        $payload = count($parts) === 3 ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $claims = $payload === false ? null : json_decode($payload, true);

        if (!is_array($claims)) {
            throw $this->failed('jeton d\'identité illisible');
        }

        $audience = $claims['aud'] ?? null;
        $nonce = $claims['nonce'] ?? null;
        $subject = $claims['sub'] ?? null;

        $checks = [
            'émetteur'     => in_array($claims['iss'] ?? null, self::ISSUERS, true),
            'destinataire' => is_string($audience) && hash_equals((string) config('services.google.client_id'), $audience),
            'expiration'   => is_numeric($claims['exp'] ?? null) && (int) $claims['exp'] > now()->getTimestamp(),
            'nonce'        => is_string($nonce) && hash_equals($state->nonce, $nonce),
            'identifiant'  => is_string($subject) && $subject !== '' && mb_strlen($subject) <= 255,
        ];

        if (in_array(false, $checks, true)) {
            throw $this->failed('jeton d\'identité refusé', ['refus' => array_keys($checks, false, true),]);
        }

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failed(string $reason, array $context = []): SocialAuthException
    {
        Log::warning('Connexion par Google : '.$reason.'.', $context);

        return SocialAuthException::providerFailed(SocialProvider::Google);
    }
}
