<?php

namespace App\Enums;

// Fournisseurs d'identité de la connexion par Google ou Facebook (KAN-2). La valeur est celle des adresses
// (`/api/auth/google/…`), de la colonne `user_social_accounts.provider` et de la clé de `config/services.php`
enum SocialProvider: string
{
    case Google = 'google';
    case Facebook = 'facebook';

    // Nom du fournisseur dans les messages et les mails
    public function label(): string
    {
        return match ($this) {
            self::Google   => 'Google',
            self::Facebook => 'Facebook',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
