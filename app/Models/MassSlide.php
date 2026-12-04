<?php

namespace App\Models;

use App\Enums\MassSlideOrigin;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Diapositive enregistrée d'une messe (KAN-124) : son rang, son origine, sa source dans la messe pour une diapositive générée,
 * et ses objets dans l'ordre d'empilement (SlideTemplate). Supprimée, une diapositive générée garde sa ligne tant que sa source
 * existe : elle ne revient pas seule (MassSlideSync).
 *
 * @property int $id
 * @property string $uuid
 * @property int $mass_id
 * @property int $position
 * @property MassSlideOrigin $origin
 * @property int|null $mass_part_id
 * @property string|null $source_key
 * @property string|null $source_hash
 * @property bool $retouched
 * @property bool $moved
 * @property list<array<string, mixed>> $objects
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class MassSlide extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'mass_id', 'position', 'origin', 'mass_part_id', 'source_key', 'source_hash', 'retouched', 'moved', 'objects',
    ];

    // Valeurs d'une diapositive neuve, lisibles avant son enregistrement (la mise à jour les compare)
    protected $attributes = [
        'retouched' => false,
        'moved'     => false,
    ];

    protected function casts(): array
    {
        return [
            'origin'    => MassSlideOrigin::class,
            'retouched' => 'boolean',
            'moved'     => 'boolean',
            'objects'   => 'array',
        ];
    }

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté (même correctif que Mass et MassPart)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function mass(): BelongsTo
    {
        return $this->belongsTo(Mass::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(MassPart::class, 'mass_part_id');
    }
}
