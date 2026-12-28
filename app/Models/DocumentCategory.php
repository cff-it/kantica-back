<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie de documents. `code` vaut `event` pour « Événementiel » (documents liés à un événement), null pour les autres ; il
 * n'est pas modifiable en masse.
 *
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class DocumentCategory extends Model
{
    public const string EVENT_CODE = 'event';

    protected $fillable = ['name',];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
