<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lieu d'un événement (KAN-117, lot 8) : nom unique, adresse et coordonnées GPS facultatives (latitude et longitude en
 * degrés décimaux, toujours ensemble). Le lien « Voir sur la carte » est calculé par le front, depuis les coordonnées ou, à
 * défaut, l'adresse. Un lieu ne se supprime que s'il ne sert à aucun événement.
 *
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $events_count
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Place extends Model
{
    protected $fillable = ['name', 'address', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return [
            'latitude'  => 'float',
            'longitude' => 'float',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
