<?php

namespace App\Models;

use App\Enums\MassElementKind;
use App\Enums\MassReading;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Élément d'une messe (KAN-107 ; partie de KAN-21) : sa copie de l'élément de la structure dont il vient (libellé, type,
 * catégorie de l'ordinaire, ce qu'il accepte), sa place dans la messe, et son contenu : un chant (`massSong`) et, pour un
 * élément qui l'accepte, un texte (prière, annonce, lecture…). La structure peut ensuite changer sans toucher à la messe.
 *
 * @property int $id
 * @property string $uuid
 * @property int $mass_id
 * @property int|null $mass_part_type_id
 * @property int $position
 * @property string $label
 * @property MassElementKind $kind
 * @property int|null $song_category_id
 * @property bool $allows_song
 * @property bool $allows_text
 * @property string|null $text
 * @property bool $projected
 * @property MassReading|null $reading
 * @property string|null $reference
 * @property string|null $title
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassPart extends Model
{
    use HasFactory, HasUuids;

    // Lecture du jour (KAN-109) : `reading` (laquelle l'élément reçoit), `reference` et `title` (le refrain pour le psaume),
    // le texte allant dans `text`
    protected $fillable = [
        'mass_id', 'mass_part_type_id', 'position', 'label', 'kind', 'song_category_id', 'allows_song', 'allows_text', 'text',
        'reading', 'reference', 'title', 'projected',
    ];

    protected function casts(): array
    {
        return [
            'kind'        => MassElementKind::class,
            'reading'     => MassReading::class,
            'allows_song' => 'boolean',
            'allows_text' => 'boolean',
            'projected'   => 'boolean',
        ];
    }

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

    // Élément de la structure dont il vient (KAN-107), `null` s'il a été retiré de la structure
    public function type(): BelongsTo
    {
        return $this->belongsTo(MassPartType::class, 'mass_part_type_id');
    }

    // Catégorie de l'ordinaire d'un chant (KAN-95), copiée de la structure : elle guide les suggestions (KAN-108)
    public function category(): BelongsTo
    {
        return $this->belongsTo(SongCategory::class, 'song_category_id');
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
