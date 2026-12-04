<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Traits\HasPermissions;

/**
 * Commission de la chorale (KAN-114) : ses membres ont, en plus des droits de leur rôle, les droits de la commission
 * (permissions Spatie, `model_has_permissions`). Le trait retire ces permissions quand la commission est supprimée.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Commission extends Model
{
    use HasPermissions;

    // Garde des permissions Spatie : celle des rôles (SyncRolesAction)
    protected $guard_name = 'web';

    protected $fillable = ['name',];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
