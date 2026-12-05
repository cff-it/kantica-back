<?php

namespace App\Models;

use App\Enums\ExternalType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Externe de la chorale (KAN-115) : une personne qui n'est pas membre (famille d'un membre, invité, musicien), sans compte, sans
 * mot de passe ni pupitre. Elle sera choisie dans les inscriptions et les présences (lot 8).
 *
 * @property int $id
 * @property string $last_name
 * @property ?string $first_name
 * @property ExternalType $type
 * @property ?int $member_id
 * @property ?string $phone
 * @property ?User $member
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class External extends Model
{
    protected $fillable = ['last_name', 'first_name', 'type', 'member_id', 'phone',];

    protected function casts(): array
    {
        return [
            'type' => ExternalType::class,
        ];
    }

    // Membre de rattachement, facultatif (un parent pour la famille)
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    // Invitations aux événements (KAN-119), une par événement au plus
    public function subscriptionGuests(): HasMany
    {
        return $this->hasMany(EventSubscriptionGuest::class);
    }

    // Présences aux événements (KAN-121), une par événement au plus
    public function eventChecks(): HasMany
    {
        return $this->hasMany(EventExternalCheck::class);
    }
}
