<?php

namespace App\Models;

use App\Enums\EventTypeCode;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Type d'événement (KAN-117, lot 8) : nom unique, couleur (« #rrggbb »), place dans la liste, masqué ou non. Un type ne se
 * supprime pas : masqué, il n'est plus proposé pour un nouvel événement, mais ses événements le gardent. `code` repère les
 * types de départ (`EventTypeCode`), null pour un type ajouté.
 *
 * @property int $id
 * @property string $name
 * @property string $color
 * @property EventTypeCode|null $code
 * @property int $position
 * @property bool $hidden
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EventType extends Model
{
    protected $fillable = ['name', 'color', 'position', 'hidden'];

    protected function casts(): array
    {
        return [
            'code'     => EventTypeCode::class,
            'position' => 'integer',
            'hidden'   => 'boolean',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
