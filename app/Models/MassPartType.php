<?php

namespace App\Models;

use App\Enums\MassElementKind;
use App\Enums\MassReading;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Élément de la structure des messes de la chorale (KAN-107 ; type de partie de KAN-21, d'où le nom de la table) : libellé
 * (`name`, unique), place (`position`), type, catégorie de l'ordinaire d'un chant (KAN-95), « Dimanche seulement », et ce
 * qu'il accepte : un chant (toujours pour un chant, facultatif sinon : psaume, prière universelle) et un texte (toujours pour
 * un élément non chanté, possible pour un chant : Credo, Pater). Une nouvelle messe recopie la structure
 * (MassRepository::createParts) ; ses éléments vivent ensuite sans elle.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $position
 * @property MassElementKind $kind
 * @property int|null $song_category_id
 * @property bool $sunday_only
 * @property bool $allows_song
 * @property bool $allows_text
 * @property MassReading|null $reading
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassPartType extends Model
{
    use HasFactory;

    // `reading` (KAN-109) : la lecture du jour que reçoit l'élément, recopiée par chaque nouvelle messe
    protected $fillable = [
        'name', 'description', 'position', 'kind', 'song_category_id', 'sunday_only', 'allows_song', 'allows_text', 'reading',
    ];

    protected function casts(): array
    {
        return [
            'kind'        => MassElementKind::class,
            'reading'     => MassReading::class,
            'sunday_only' => 'boolean',
            'allows_song' => 'boolean',
            'allows_text' => 'boolean',
        ];
    }

    public function massParts(): HasMany
    {
        return $this->hasMany(MassPart::class);
    }

    // Catégorie de l'ordinaire d'un chant (KAN-95, famille `ordinary`) : elle guide les suggestions de chants (KAN-108)
    public function category(): BelongsTo
    {
        return $this->belongsTo(SongCategory::class, 'song_category_id');
    }
}
