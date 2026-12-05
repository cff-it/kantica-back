<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invité d'une inscription (KAN-119, lot 8) : un externe, invité une fois par événement au plus (index unique sur
 * `event_id` et `external_id`). Les invités s'écrivent par `EventSubscription::guests()` ; ce modèle sert aux comptes.
 *
 * @property int $id
 * @property int $event_subscription_id
 * @property int $event_id
 * @property int $external_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EventSubscriptionGuest extends Model
{
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(EventSubscription::class, 'event_subscription_id');
    }

    public function external(): BelongsTo
    {
        return $this->belongsTo(External::class);
    }
}
