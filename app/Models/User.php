<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Notifications\VerifyEmailNotification;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $mail null pour un membre ajouté sans adresse par le bureau : ni connexion ni mail
 * @property string|null $last_name
 * @property string|null $nick_name
 * @property string|null $token
 * @property string|null $password null pour un compte créé par Google ou Facebook (KAN-2), tant qu'il n'en a pas choisi
 * @property UserStatus $status
 * @property Carbon|null $email_verified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, MustVerifyEmailTrait, Notifiable;

    protected $fillable = [
        'mail',
        'last_name',
        'nick_name',
        'token',
        'password',
        'status',
    ];

    // KAN-113 : l'UUID des adresses (`/members/{uuid}`, `/users/{uuid}`), reçu à la création ; `id` reste la clé interne.
    // Sans cette méthode, HasUuids écrirait l'UUID dans `id` (même correctif que Mass)
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // Préférences du compte (KAN-103) : voir UserPreferences
            'preferences' => 'array',
            'password'          => 'hashed',
            'status'            => UserStatus::class,
        ];
    }

    // Sanctum utilise `mail` comme champ d'email. Null pour un compte sans adresse (jamais trouvé par une adresse)
    public function getEmailForPasswordReset(): ?string
    {
        return $this->mail;
    }

    // Les notifications mail utilisent `mail` au lieu de `email`. Sans adresse (null), Laravel n'envoie rien
    public function routeNotificationForMail(): ?string
    {
        return $this->mail;
    }

    // La vérification d'email utilise `mail` au lieu de `email`
    public function getEmailForVerification(): ?string
    {
        return $this->mail;
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    public function firstnames(): HasMany
    {
        return $this->hasMany(Firstname::class)->orderBy('order');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    // Une ligne par sacrement (baptême, première communion, confirmation, mariage)
    public function sacraments(): HasMany
    {
        return $this->hasMany(UserSacrament::class);
    }

    public function engagement(): HasOne
    {
        return $this->hasOne(UserEngagement::class);
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(UserEmergencyContact::class);
    }

    public function massRoleAssignments(): HasMany
    {
        return $this->hasMany(MassRoleAssignment::class);
    }

    public function eventSubscriptions(): HasMany
    {
        return $this->hasMany(EventSubscription::class);
    }

    public function eventChecks(): HasMany
    {
        return $this->hasMany(EventCheck::class);
    }

    // Paiements de cotisations reçus du membre (KAN-120), annulés compris
    public function duesPayments(): HasMany
    {
        return $this->hasMany(EventDuesPayment::class);
    }

    // Commissions du compte (KAN-114) : leurs droits s'ajoutent à ceux de son rôle (UserRightsService)
    public function commissions(): BelongsToMany
    {
        return $this->belongsToMany(Commission::class)->withTimestamps();
    }

    // Externes rattachés au membre (KAN-115) : sa famille, par exemple
    public function externals(): HasMany
    {
        return $this->hasMany(External::class, 'member_id');
    }

    // Comptes Google et Facebook liés (KAN-2) : un par fournisseur au plus
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(UserSocialAccount::class);
    }
}
