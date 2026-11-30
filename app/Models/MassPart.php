<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $uuid
 * @property int $mass_id
 * @property int $mass_part_type_id
 * @property int|null $prayer_id
 * @property string|null $antiphon
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassPart extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['mass_id', 'mass_part_type_id', 'prayer_id', 'antiphon'];

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté. Sans cette méthode, HasUuids écrivait l'UUID
    // dans `id` (bigint) et la création des parties d'une messe échouait (KAN-21, même correctif que Song et SongTheme)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function mass(): BelongsTo
    {
        return $this->belongsTo(Mass::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(MassPartType::class, 'mass_part_type_id');
    }

    public function prayer(): BelongsTo
    {
        return $this->belongsTo(Prayer::class);
    }

    public function massSongs(): HasMany
    {
        return $this->hasMany(MassSong::class);
    }

    // Cantique de la partie (KAN-7) : un seul par partie (index unique sur `mass_songs.mass_part_id`), ou aucun
    public function massSong(): HasOne
    {
        return $this->hasOne(MassSong::class);
    }
}
