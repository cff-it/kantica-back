<?php

namespace App\Models;

use App\Enums\SocialProvider;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compte Google ou Facebook lié à un compte Kantica (KAN-2).
 *
 * @property int $id
 * @property int $user_id
 * @property SocialProvider $provider
 * @property string $provider_user_id identifiant du compte chez le fournisseur : la clé de la liaison, jamais son adresse
 * @property string|null $email adresse donnée par le fournisseur, pour l'affichage seulement
 * @property string|null $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class UserSocialAccount extends Model
{
    protected $fillable = ['user_id', 'provider', 'provider_user_id', 'email', 'name',];

    protected function casts(): array
    {
        return ['provider' => SocialProvider::class,];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
