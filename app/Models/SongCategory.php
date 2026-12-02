<?php

namespace App\Models;

use App\Enums\SongCategoryFamily;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Catégorie de chants (KAN-95, ancien thème liturgique de KAN-23) : un nom unique dans sa famille, une couleur
 * (« #rrggbb ») et une famille (temps liturgique, ordinaire de la liturgie, thème). `code` est celui de LiturgicalSeason
 * pour un temps liturgique, null sinon. Un chant peut avoir plusieurs catégories, dans plusieurs familles (table de
 * liaison `song_song_category`).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $color
 * @property SongCategoryFamily $family
 * @property string|null $code
 * @property int|null $songs_count
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SongCategory extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'color', 'family', 'code'];

    protected function casts(): array
    {
        return [
            'family' => SongCategoryFamily::class,
        ];
    }

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté (sinon HasUuids écrirait l'UUID dans `id`)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class, 'song_song_category');
    }
}
