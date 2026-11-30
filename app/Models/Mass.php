<?php

namespace App\Models;

use App\Enums\LiturgicalCycle;
use App\Enums\LiturgicalSeason;
use App\Enums\MassRoleName;
use App\Support\LiturgicalCalendar;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Messe (KAN-21, US-16) : date, nom liturgique et cycle des lectures, saisis à la création ; le temps liturgique se déduit
 * de la date. Ses parties (Entrée … Envoi) sont créées vides avec elle (CreateMassAction).
 *
 * @property int $id
 * @property Carbon $date
 * @property string|null $liturgical_name
 * @property LiturgicalCycle|null $prayer_cycle
 * @property string|null $notes
 * @property bool $is_public
 * @property string|null $share_token
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Mass extends Model
{
    use HasFactory;

    // `share_token` (KAN-11) n'est pas remplissable en masse : seul MassRepository::share le pose, jamais une saisie
    protected $fillable = ['date', 'liturgical_name', 'prayer_cycle', 'notes', 'is_public', 'created_by'];

    protected function casts(): array
    {
        return [
            'date'         => 'date',
            'prayer_cycle' => LiturgicalCycle::class,
            'is_public'    => 'boolean',
        ];
    }

    // Parties dans l'ordre liturgique : créées dans cet ordre, elles se lisent par identifiant
    public function parts(): HasMany
    {
        return $this->hasMany(MassPart::class)->orderBy('id');
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(MassRoleAssignment::class);
    }

    // Animateurs de la messe (KAN-26) : les affectations du rôle de messe « Animation »
    public function animationAssignments(): HasMany
    {
        return $this->hasMany(MassRoleAssignment::class)
            ->whereRelation('massRole', 'name', MassRoleName::Animation->value);
    }

    // Créateur de la messe (KAN-21) : avec l'admin, le seul à pouvoir la supprimer (MassPolicy::delete)
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Temps liturgique (badge « Temps » de la liste) : toujours calculé d'après la date, jamais enregistré
    public function liturgicalSeason(): LiturgicalSeason
    {
        return LiturgicalCalendar::seasonOf($this->date);
    }
}
