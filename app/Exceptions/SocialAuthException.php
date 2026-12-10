<?php

namespace App\Exceptions;

use App\Enums\SocialProvider;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Refus de la connexion par Google ou Facebook (KAN-2) : rendu en JSON avec un code que les écrans reconnaissent (retour du
// fournisseur, « Comptes liés ») pour dire quoi faire. Aucun de ces refus n'est une panne : ils ne sont pas journalisés
// (HttpException) ; l'échec d'un appel au fournisseur l'est, par le client qui le constate
class SocialAuthException extends HttpException
{
    public const string PROVIDER_DISABLED = 'SOCIAL_PROVIDER_DISABLED';

    public const string STATE_INVALID = 'SOCIAL_STATE_INVALID';

    public const string PROVIDER_FAILED = 'SOCIAL_PROVIDER_FAILED';

    public const string TICKET_INVALID = 'SOCIAL_TICKET_INVALID';

    public const string IDENTITY_ALREADY_LINKED = 'SOCIAL_IDENTITY_ALREADY_LINKED';

    public const string PROVIDER_ALREADY_LINKED = 'SOCIAL_PROVIDER_ALREADY_LINKED';

    public const string EMAIL_MISSING = 'SOCIAL_EMAIL_MISSING';

    public const string EMAIL_TAKEN = 'SOCIAL_EMAIL_TAKEN';

    public const string PASSWORD_REQUIRED = 'SOCIAL_PASSWORD_REQUIRED';

    public const string NOT_LINKED = 'SOCIAL_ACCOUNT_NOT_LINKED';

    public const string LAST_LOGIN_METHOD = 'SOCIAL_LAST_LOGIN_METHOD';

    public const string TOO_MANY_ATTEMPTS = 'SOCIAL_TOO_MANY_ATTEMPTS';

    /**
     * @param  array<string, string>  $headers
     */
    private function __construct(
        int $status,
        string $message,
        public readonly string $errorCode,
        array $headers = [],
    ) {
        parent::__construct($status, $message, null, $headers);
    }

    // Fournisseur sans clés (`config/services.php`) : il n'est pas proposé
    public static function providerDisabled(SocialProvider $provider): self
    {
        return new self(404, "La connexion avec {$provider->label()} n'est pas proposée.", self::PROVIDER_DISABLED);
    }

    // `state` inconnu, expiré, déjà servi, ou revenu pour un autre fournisseur, une autre intention ou un autre compte
    public static function stateInvalid(SocialProvider $provider): self
    {
        return new self(
            422,
            "Cette demande de connexion avec {$provider->label()} a expiré ou a déjà servi : recommencez.",
            self::STATE_INVALID,
        );
    }

    // Le fournisseur a refusé le code, n'a pas répondu, ou a répondu autre chose qu'une identité
    public static function providerFailed(SocialProvider $provider): self
    {
        return new self(
            503,
            "{$provider->label()} n'a pas confirmé votre identité : recommencez dans un instant.",
            self::PROVIDER_FAILED,
        );
    }

    // Ticket inconnu ou expiré (15 minutes)
    public static function ticketInvalid(): self
    {
        return new self(422, 'Cette demande a expiré : recommencez la connexion.', self::TICKET_INVALID);
    }

    // Ticket qui vient de servir : de deux demandes de liaison arrivées ensemble, l'autre a ouvert la session. L'identité est
    // liée au compte, par l'une ou par l'autre : le message le dit, plutôt qu'une demande « expirée », et la personne entre
    // avec le fournisseur (troisième revue de la PR)
    public static function ticketAlreadyUsed(SocialProvider $provider): self
    {
        return new self(
            422,
            "Cette demande a déjà servi : votre compte {$provider->label()} est lié à votre compte Kantica. Connectez-vous avec "
            ."{$provider->label()}.",
            self::TICKET_INVALID,
        );
    }

    // Trop de mots de passe faux pour un même ticket : il est détruit
    public static function tooManyAttempts(): self
    {
        return new self(422, 'Trop d\'essais : recommencez la connexion.', self::TICKET_INVALID);
    }

    // Trop de mots de passe faux pour une même adresse, quels que soient les tickets : elle attend. Le ticket reste valable.
    // Le message donne le chemin qui reste ouvert pendant l'attente (la session vaut preuve dans « Comptes liés ») : quelqu'un
    // d'autre a pu épuiser les essais de cette adresse
    public static function tooManyPasswordAttempts(SocialProvider $provider, int $seconds): self
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return new self(
            429,
            'Trop de mots de passe faux pour cette adresse : réessayez dans '.$minutes.' minute'.($minutes > 1 ? 's' : '')
            .'. En attendant, connectez-vous à Kantica avec votre mot de passe (ou « Mot de passe oublié »), puis liez votre '
            ."compte {$provider->label()} depuis « Comptes liés », dans votre profil.",
            self::TOO_MANY_ATTEMPTS,
            ['Retry-After' => (string) max(1, $seconds),],
        );
    }

    // Une identité n'est liée qu'à un seul compte Kantica, et n'en change jamais d'elle-même
    public static function identityAlreadyLinked(SocialProvider $provider): self
    {
        return new self(
            409,
            "Ce compte {$provider->label()} est déjà lié à un autre compte Kantica.",
            self::IDENTITY_ALREADY_LINKED,
        );
    }

    // Un compte Kantica n'a qu'un compte lié par fournisseur
    public static function providerAlreadyLinked(SocialProvider $provider): self
    {
        return new self(
            409,
            "Un autre compte {$provider->label()} est déjà lié à ce compte Kantica : déliez-le d'abord.",
            self::PROVIDER_ALREADY_LINKED,
        );
    }

    // Création d'un compte sans adresse (Facebook) : impossible, l'adresse désigne le compte
    public static function emailMissing(SocialProvider $provider): self
    {
        return new self(
            422,
            "{$provider->label()} ne nous a pas donné votre adresse email : elle est nécessaire pour créer un compte.",
            self::EMAIL_MISSING,
        );
    }

    public static function emailTaken(): self
    {
        return new self(
            409,
            'Un compte Kantica existe déjà avec cette adresse : liez-le plutôt que d\'en créer un autre.',
            self::EMAIL_TAKEN,
        );
    }

    // Liaison demandée sans mot de passe alors que le fournisseur ne fait pas foi pour l'adresse d'un compte
    public static function passwordRequired(): self
    {
        return new self(
            422,
            'Saisissez l\'adresse et le mot de passe de votre compte Kantica pour le lier.',
            self::PASSWORD_REQUIRED,
        );
    }

    public static function notLinked(SocialProvider $provider): self
    {
        return new self(404, "Aucun compte {$provider->label()} n'est lié à votre compte.", self::NOT_LINKED);
    }

    public static function lastLoginMethod(SocialProvider $provider): self
    {
        return new self(
            409,
            "Ce compte {$provider->label()} est votre seul moyen de connexion : liez d'abord un autre compte, ou choisissez "
            .'un mot de passe avec « Mot de passe oublié » sur l\'écran de connexion, ce qui le déliera.',
            self::LAST_LOGIN_METHOD,
        );
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage(), 'code' => $this->errorCode,],
            $this->getStatusCode(),
            $this->getHeaders(),
        );
    }
}
