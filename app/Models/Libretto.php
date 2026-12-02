<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Livret de la chorale (KAN-96) : un nom unique et la couleur de sa couverture. Les chants y ont chacun une page.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $color
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Libretto extends Model
{
    use HasFactory, HasUuids;

    // Pluriel italien : Eloquent déduirait `librettos`
    protected $table = 'libretti';

    protected $fillable = ['name', 'color',];

    // `HasUuids` vise sinon la clé `id`, entière : toute création échouerait sous PostgreSQL (même défaut que `Song`)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class, 'song_libretti')->withPivot('page');
    }
}
