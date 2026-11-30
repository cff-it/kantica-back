<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Type de partie d'une messe (Entrée, Kyrie… Envoi), rangé dans l'ordre liturgique par `position` (migration
 * 2026_11_30_000001, KAN-21).
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassPartType extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'position'];

    public function massParts(): HasMany
    {
        return $this->hasMany(MassPart::class);
    }
}
