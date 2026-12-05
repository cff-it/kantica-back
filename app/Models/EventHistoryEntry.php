<?php

namespace App\Models;

use App\Enums\EventHistoryType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de l'historique des modifications d'un événement (KAN-123, lot 8). Écrite par `EventHistoryService` au moment du
 * changement, dans la même transaction, et jamais modifiée ensuite : aucune route n'écrit dans l'historique. Les noms
 * (`author_name`, `subject_name`) et les valeurs (`lines`) sont des textes figés à l'écriture.
 *
 * @property int $id
 * @property int $event_id
 * @property EventHistoryType $type
 * @property int|null $author_id
 * @property string $author_name
 * @property string|null $subject_name
 * @property list<array{label: string, old: string|null, new: string}> $lines
 * @property Carbon $created_at
 * @property-read Event $event
 * @property-read User|null $author
 */
class EventHistoryEntry extends Model
{
    // Une ligne ne change jamais : pas de date de mise à jour
    public const UPDATED_AT = null;

    protected $fillable = ['event_id', 'type', 'author_id', 'author_name', 'subject_name', 'lines', 'created_at',];

    protected function casts(): array
    {
        return [
            'type'       => EventHistoryType::class,
            'lines'      => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
