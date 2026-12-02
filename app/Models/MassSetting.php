<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Messe chantée (KAN-99) : un groupe de chants composés ensemble, un nom unique et un compositeur facultatif.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string|null $composer
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MassSetting extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'composer',];

    // `HasUuids` vise sinon la clé `id`, entière : toute création échouerait sous PostgreSQL (même défaut que `Song`)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // Chants de la messe chantée, par titre (tri SQL simple : l'écran les relit sans casse ni accents si besoin)
    public function songs(): HasMany
    {
        return $this->hasMany(Song::class)->orderBy('title');
    }
}
