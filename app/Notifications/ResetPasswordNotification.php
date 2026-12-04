<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lien de réinitialisation du mot de passe (KAN-85), vers l'écran « Nouveau mot de passe » du front (`kantica.front_url`),
 * avec le jeton et l'adresse du compte.
 *
 * Le mail passe par la file d'attente : `ShouldBeEncrypted` chiffre la tâche, pour que le jeton, rangé haché dans
 * `password_reset_tokens`, ne soit jamais écrit en clair dans la table `jobs`.
 */
class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter]
        public readonly string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail',];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Réinitialisez votre mot de passe Kantica')
            ->markdown('mail.password-reset', [
                'url'     => $this->url($notifiable),
                'minutes' => (int) config('auth.passwords.users.expire'),
            ]);
    }

    private function url(User $notifiable): string
    {
        return config('kantica.front_url').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'mail'  => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
