<?php

namespace App\Notifications;

use App\Enums\SocialProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Un compte Google ou Facebook n'est plus lié au compte Kantica (KAN-2) : le compte en est informé par mail.
 */
class SocialAccountUnlinkedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly SocialProvider $provider,
        // Adresse du compte chez le fournisseur, absente quand il n'en donnait pas
        public readonly ?string $email,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail',];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("Un compte {$this->provider->label()} n'est plus lié à votre compte Kantica")
            ->markdown('mail.social-account-unlinked', [
                'provider' => $this->provider->label(),
                'email'    => $this->email,
            ]);
    }
}
