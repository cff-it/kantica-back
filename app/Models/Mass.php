<?php

namespace App\Models;

use App\Enums\LiturgicalCycle;
use App\Enums\LiturgicalSeason;
use App\Enums\MassRoleName;
use App\Enums\MassStatus;
use App\Support\ChoirTime;
use App\Support\LiturgicalCalendar;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Messe (KAN-21, US-16) : date, nom liturgique et cycle des lectures, saisis à la création ; le temps liturgique se déduit
 * de la date. Ses éléments, copie de la structure des messes (KAN-107 : Chant d'entrée … Envoi), sont créés vides avec elle
 * (CreateMassAction).
 *
 * @property int $id
 * @property string $uuid
 * @property Carbon $date
 * @property string|null $time
 * @property bool $is_sunday_mass
 * @property string|null $liturgical_name
 * @property LiturgicalCycle|null $prayer_cycle
 * @property string|null $notes
 * @property MassStatus $status
 * @property bool $is_public
 * @property string|null $share_token
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Mass extends Model
{
    use HasFactory, HasUuids;

    // `share_token` (KAN-11) et `status` (KAN-110) ne sont pas remplissables en masse : seul MassRepository::setStatus les
    // pose, jamais une saisie. `is_public` (KAN-11) n'est plus lu depuis KAN-110 : le statut le remplace
    protected $fillable = ['date', 'time', 'is_sunday_mass', 'liturgical_name', 'prayer_cycle', 'notes', 'created_by'];

    // Adresses (KAN-105) : l'UUID est dans la colonne `uuid`, posé à la création ; `id` reste l'entier auto-incrémenté, clé
    // interne. Sans cette méthode, HasUuids écrirait l'UUID dans `id` (même correctif que MassPart et Song)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return [
            'date'           => 'date',
            'is_sunday_mass' => 'boolean',
            'prayer_cycle'   => LiturgicalCycle::class,
            'status'         => MassStatus::class,
            'is_public'      => 'boolean',
        ];
    }

    // Heure de la messe (KAN-106), « HH:MM » ou null : PostgreSQL la rend avec les secondes (« 10:00:00 »), SQLite telle
    // qu'elle a été écrite
    protected function time(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }

    // Éléments dans leur ordre (KAN-107) : leur place dans la messe, puis leur identifiant
    public function parts(): HasMany
    {
        return $this->hasMany(MassPart::class)->orderBy('position')->orderBy('id');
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

    // Statut affiché du programme (KAN-110) : « Terminé » pour un programme prêt dont la date est passée, à l'heure de la
    // chorale ; sinon le statut rangé
    public function effectiveStatus(): MassStatus
    {
        return MassStatus::effective($this->status ?? MassStatus::Draft, $this->date, ChoirTime::today());
    }
}
