<?php

namespace App\Notifications;

use App\Enums\SocialProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Un compte Google ou Facebook vient d'être lié au compte Kantica (KAN-2) : le compte en est informé par mail. Si ce n'est pas
 * lui, le mail lui dit comment reprendre la main : un nouveau mot de passe ferme les sessions et délie les comptes liés.
 */
class SocialAccountLinkedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly SocialProvider $provider,
        // Adresse du compte chez le fournisseur, absente quand il n'en donne pas
        public readonly ?string $email,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail',];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("Un compte {$this->provider->label()} est lié à votre compte Kantica")
            ->markdown('mail.social-account-linked', [
                'provider' => $this->provider->label(),
                'email'    => $this->email,
                'url'      => config('kantica.front_url').'/profile/linked-accounts',
            ]);
    }
}
