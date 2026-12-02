<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Page d'un chant dans un livret (KAN-96) : une ligne par chant et par livret, page de 1 à 9999. Écrite par
 * `SongRepository::setLibretti`, qui pose l'UUID par le modèle (la relation `belongsToMany` ne le ferait pas).
 *
 * @property int $id
 * @property string $uuid
 * @property int $song_id
 * @property int $libretto_id
 * @property int $page
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SongLibretto extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'song_libretti';

    protected $fillable = ['song_id', 'libretto_id', 'page',];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    public function libretto(): BelongsTo
    {
        return $this->belongsTo(Libretto::class);
    }
}
