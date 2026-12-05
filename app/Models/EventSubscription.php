<?php

namespace App\Models;

use App\Enums\SubscriptionReason;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Inscription d'un membre à un événement (KAN-119, lot 8), une par membre et par événement : motif et message facultatifs,
 * invités choisis parmi les externes. « Annuler mon inscription » pose `cancelled_at` et `cancellation_message` ; la ligne
 * reste (le responsable lit l'annulation), et une nouvelle inscription la reprend.
 *
 * @property int $id
 * @property int $user_id
 * @property int $event_id
 * @property Carbon $subscribed_at
 * @property bool $has_paid
 * @property Carbon|null $paid_at
 * @property SubscriptionReason|null $reason
 * @property string|null $message
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_message
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read Event $event
 * @property-read Collection<int, External> $guests
 */
class EventSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'event_id', 'subscribed_at', 'has_paid', 'paid_at', 'reason', 'message', 'cancelled_at',
        'cancellation_message',
    ];

    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
            'has_paid'      => 'boolean',
            'paid_at'       => 'datetime',
            'reason'        => SubscriptionReason::class,
            'cancelled_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    // Invités (KAN-119) : des externes ; `event_id` redit l'événement de l'inscription (un externe invité une fois par
    // événement)
    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(External::class, 'event_subscription_guests')
            ->withPivot('event_id')
            ->withTimestamps();
    }
}
