<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Présence d'un externe à un événement (KAN-121, lot 8), à part de celles des membres (`EventCheck`) : jamais comptée dans
 * les classements, l'historique de présence ni les comptes de présents. Une par externe et par événement (index unique).
 *
 * @property int $id
 * @property int $event_id
 * @property int $external_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EventExternalCheck extends Model
{
    protected $fillable = ['event_id', 'external_id',];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function external(): BelongsTo
    {
        return $this->belongsTo(External::class);
    }
}
