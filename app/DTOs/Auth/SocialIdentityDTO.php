<?php

namespace App\DTOs\Auth;

use App\Enums\SocialProvider;

// Identité rendue par Google ou Facebook une fois le code d'autorisation échangé (KAN-2). Aucun jeton du fournisseur n'y
// figure : il ne sert qu'à la lire
class SocialIdentityDTO
{
    public function __construct(
        public readonly SocialProvider $provider,
        // Identifiant du compte chez le fournisseur : la seule clé d'une liaison (une adresse peut changer de main)
        public readonly string $providerUserId,
        // Absente quand le fournisseur n'en donne pas (compte Facebook créé par téléphone, permission refusée)
        public readonly ?string $email,
        // Le fournisseur fait foi pour cette adresse (Google : adresse Gmail, ou domaine Google Workspace vérifié) : elle vaut
        // alors une adresse vérifiée. Jamais vrai pour Facebook, qui ne dit pas si l'adresse a été vérifiée
        public readonly bool $emailTrusted,
        public readonly ?string $name,
        public readonly ?string $firstName,
        public readonly ?string $lastName,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider'         => $this->provider->value,
            'provider_user_id' => $this->providerUserId,
            'email'            => $this->email,
            'email_trusted'    => $this->emailTrusted,
            'name'             => $this->name,
            'first_name'       => $this->firstName,
            'last_name'        => $this->lastName,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            provider: SocialProvider::from($data['provider']),
            providerUserId: $data['provider_user_id'],
            email: $data['email'],
            emailTrusted: $data['email_trusted'],
            name: $data['name'],
            firstName: $data['first_name'],
            lastName: $data['last_name'],
        );
    }
}
