<?php

namespace App\Enums;

/**
 * Ce qu'une ligne de l'historique d'un événement raconte (KAN-123, lot 8) : une inscription créée, modifiée, annulée ou reprise
 * après une annulation ; un paiement de cotisation enregistré ou annulé ; les présences saisies une première fois, puis
 * corrigées ; un externe supprimé de la liste des externes, ce qui le retire des invités et des présents de l'événement.
 */
enum EventHistoryType: string
{
    case SubscriptionCreated = 'subscription_created';
    case SubscriptionUpdated = 'subscription_updated';
    case SubscriptionCancelled = 'subscription_cancelled';
    case SubscriptionResumed = 'subscription_resumed';
    case PaymentRecorded = 'payment_recorded';
    case PaymentCancelled = 'payment_cancelled';
    case AttendancesRecorded = 'attendances_recorded';
    case AttendancesCorrected = 'attendances_corrected';
    case ExternalDeleted = 'external_deleted';

    /**
     * Les lignes réservées à qui suit les cotisations.
     *
     * @return list<self>
     */
    public static function payments(): array
    {
        return [self::PaymentRecorded, self::PaymentCancelled,];
    }
}
