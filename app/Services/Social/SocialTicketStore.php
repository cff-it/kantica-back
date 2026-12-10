<?php

namespace App\Services\Social;

use App\DTOs\Auth\SocialIdentityDTO;
use App\Exceptions\SocialAuthException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Identités en attente de confirmation (KAN-2). Quand Google ou Facebook rend une identité qu'aucun compte Kantica ne porte
 * encore, elle est gardée ici quinze minutes sous un « ticket » aléatoire remis à l'écran, qui demande alors à la personne de
 * créer son compte ou de lier le sien. L'identité vérifiée ne repasse donc jamais par le navigateur : seul le ticket revient.
 *
 * Cinq mots de passe faux détruisent le ticket. La clé du cache est son empreinte. Comme pour le `state`, ne jamais appeler ce
 * service dans une transaction qui peut être annulée : un essai manqué ne serait pas compté, un ticket consommé reviendrait.
 */
class SocialTicketStore
{
    public const int MINUTES = 15;

    public const int MAX_FAILURES = 5;

    public function issue(SocialIdentityDTO $identity): string
    {
        $ticket = Str::random(64);

        Cache::put($this->key($ticket), $identity->toArray(), now()->addMinutes(self::MINUTES));

        return $ticket;
    }

    // L'identité gardée sous ce ticket, qui reste valable (il est retiré une fois le compte créé ou lié). Ticket inconnu,
    // expiré ou détruit : SocialAuthException (422)
    public function find(#[\SensitiveParameter] string $ticket): SocialIdentityDTO
    {
        $stored = Cache::get($this->key($ticket));

        if (!is_array($stored)) {
            throw SocialAuthException::ticketInvalid();
        }

        return SocialIdentityDTO::fromArray($stored);
    }

    public function forget(#[\SensitiveParameter] string $ticket): void
    {
        Cache::forget($this->key($ticket));
        Cache::forget($this->failuresKey($ticket));
    }

    // Retire le ticket qui vient de lier un compte. Vrai pour une seule demande, même quand deux arrivent ensemble (`add` est
    // atomique) : un ticket n'ouvre qu'une session. La marque dure ce qu'aurait duré le ticket
    public function consume(#[\SensitiveParameter] string $ticket): bool
    {
        $first = Cache::add($this->consumedKey($ticket), true, now()->addMinutes(self::MINUTES));

        $this->forget($ticket);

        return $first;
    }

    // Compte un mot de passe faux. Au cinquième, le ticket est détruit : vrai, et la personne recommence chez le fournisseur
    public function recordFailure(#[\SensitiveParameter] string $ticket): bool
    {
        Cache::add($this->failuresKey($ticket), 0, now()->addMinutes(self::MINUTES));

        if ((int) Cache::increment($this->failuresKey($ticket)) < self::MAX_FAILURES) {
            return false;
        }

        $this->forget($ticket);

        return true;
    }

    private function key(string $ticket): string
    {
        return 'social:ticket:'.hash('sha256', $ticket);
    }

    private function failuresKey(string $ticket): string
    {
        return 'social:ticket-failures:'.hash('sha256', $ticket);
    }

    private function consumedKey(string $ticket): string
    {
        return 'social:ticket-consumed:'.hash('sha256', $ticket);
    }
}
