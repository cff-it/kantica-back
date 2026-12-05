<?php

namespace App\Mail;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Annulation d'une inscription (KAN-119), pour le responsable de l'événement : qui annule, l'événement, son message et un
 * lien vers la fiche (« Annuler mon inscription », décision du cadrage du lot 8). Mis en file d'attente.
 */
class SubscriptionCancelledMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $managerFirstName,
        public readonly string $memberName,
        public readonly string $eventName,
        public readonly string $eventDate,
        public readonly string $cancellationMessage,
        public readonly string $eventUrl,
    ) {}

    // « samedi 12 décembre 2026 à 17 h » ou « … à 17 h 30 », à l'heure de la chorale
    public static function formatDate(Carbon $date): string
    {
        $local = $date->copy()->setTimezone(config('kantica.timezone'))->locale('fr');

        return $local->isoFormat($local->minute === 0 ? 'dddd D MMMM YYYY [à] H [h]' : 'dddd D MMMM YYYY [à] H [h] mm');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Annulation d\'une inscription : '.$this->eventName);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.subscription-cancelled');
    }
}
