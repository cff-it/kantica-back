<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement de la cotisation d'un événement par un inscrit (KAN-120, lot 8) : montant en ariary, date du paiement et
 * commentaire facultatif, saisis par qui suit les cotisations. Un paiement erroné est annulé (`cancelled_at`,
 * `cancelled_by`), jamais effacé : seuls les paiements non annulés comptent dans ce qui est payé.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property int $amount
 * @property Carbon $paid_on
 * @property string|null $comment
 * @property int|null $recorded_by
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Event $event
 * @property-read User $user
 * @property-read User|null $recorder
 * @property-read User|null $canceller
 */
class EventDuesPayment extends Model
{
    // L'annulation (`cancelled_at`, `cancelled_by`) passe par `EventDuesRepository::cancel`
    protected $fillable = ['event_id', 'user_id', 'amount', 'paid_on', 'comment', 'recorded_by',];

    protected function casts(): array
    {
        return [
            'amount'       => 'integer',
            'paid_on'      => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
