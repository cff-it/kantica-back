<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Image envoyée pour les diapositives d'une messe (KAN-127) : son fichier sur le disque des images
 * (`kantica.slide_images.disk`), son type, sa taille affichée (orientation EXIF appliquée) et son poids. Un objet image d'une
 * diapositive cite son UUID (SlideTemplate).
 *
 * @property int $id
 * @property string $uuid
 * @property int $mass_id
 * @property string $path
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $orientation
 * @property int $size
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassSlideImage extends Model
{
    use HasUuids;

    protected $fillable = ['mass_id', 'path', 'mime', 'width', 'height', 'orientation', 'size',];

    protected function casts(): array
    {
        return [
            'width'       => 'integer',
            'height'      => 'integer',
            'orientation' => 'integer',
            'size'        => 'integer',
        ];
    }

    // L'UUID est dans la colonne `uuid` ; `id` reste l'entier auto-incrémenté (même correctif que MassSlide)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function mass(): BelongsTo
    {
        return $this->belongsTo(Mass::class);
    }
}
