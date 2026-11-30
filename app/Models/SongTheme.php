<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Thème liturgique d'un cantique (KAN-23) : nom unique et couleur libre (« #rrggbb »), administrés par l'admin. Un cantique
 * peut avoir plusieurs thèmes (table de liaison `song_song_theme` du MCD).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $color
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SongTheme extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'color'];

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté. Sans cette méthode, HasUuids écrivait l'UUID
    // dans `id` (bigint) et la création d'un thème échouait sous PostgreSQL (même correctif que Song, KAN-23)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class, 'song_song_theme');
    }
}
