<?php

namespace App\Services\Social;

use App\DTOs\Auth\SocialStateDTO;
use App\Enums\SocialIntent;
use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Demandes envoyées à Google ou Facebook (KAN-2). Le `state` est créé ici, jamais par le navigateur, et gardé en cache dix
 * minutes avec ce qui doit revenir avec lui : fournisseur, intention, compte pour une liaison, adresse de retour, vérificateur
 * PKCE et nonce. Il ne sert qu'une fois : lu au retour, il est retiré, que le retour soit accepté ou non, et de deux retours
 * arrivés ensemble un seul l'obtient.
 *
 * La clé du cache est l'empreinte du `state` : la table du cache ne contient aucun `state` utilisable. Le cache s'écrit par la
 * connexion de la base : ne jamais appeler ce service dans une transaction qui peut être annulée, un `state` consommé
 * reviendrait.
 */
class SocialStateStore
{
    public const int MINUTES = 10;

    public function issue(SocialProvider $provider, SocialIntent $intent, ?int $userId, string $redirectUri): SocialStateDTO
    {
        $state = new SocialStateDTO(
            value: Str::random(48),
            provider: $provider,
            intent: $intent,
            userId: $userId,
            redirectUri: $redirectUri,
            // 64 caractères alphanumériques : dans les bornes (43 à 128) et l'alphabet de la RFC 7636
            codeVerifier: Str::random(64),
            nonce: Str::random(32),
        );

        Cache::put($this->key($state->value), $state->toArray(), now()->addMinutes(self::MINUTES));

        return $state;
    }

    // Le `state` revenu du fournisseur, rendu une seule fois et seulement à la demande qui l'a créé : même fournisseur, même
    // intention, même compte. Sinon SocialAuthException (422)
    public function consume(string $value, SocialProvider $provider, SocialIntent $intent, ?int $userId): SocialStateDTO
    {
        $stored = Cache::get($this->key($value));

        // `Cache::pull` lit puis efface, en deux temps : deux retours arrivés ensemble liraient tous les deux le `state`. La
        // marque posée par `add`, atomique, n'est obtenue que par un seul des deux ; elle dure ce qu'aurait duré le `state`
        $first = is_array($stored) && Cache::add($this->consumedKey($value), true, now()->addMinutes(self::MINUTES));

        Cache::forget($this->key($value));

        $state = $first ? SocialStateDTO::fromArray($value, $stored) : null;

        if ($state === null || $state->provider !== $provider || $state->intent !== $intent || $state->userId !== $userId) {
            throw SocialAuthException::stateInvalid($provider);
        }

        return $state;
    }

    private function key(string $value): string
    {
        return 'social:state:'.hash('sha256', $value);
    }

    private function consumedKey(string $value): string
    {
        return 'social:state-consumed:'.hash('sha256', $value);
    }
}
