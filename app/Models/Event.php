<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\EventTypeCode;
use App\Enums\SubscriptionsStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Événement (KAN-12 ; type, lieu, responsable, annulation et UUID depuis KAN-117). Désigné par son UUID dans les adresses ;
 * l'identifiant reste la clé des tables liées. `dues_amount` (KAN-120) : cotisation par personne, en ariary, null sans
 * cotisation.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property int $event_type_id
 * @property Carbon $date_start
 * @property Carbon|null $date_end
 * @property int|null $place_id
 * @property int|null $manager_id
 * @property int|null $dues_amount
 * @property Carbon|null $attendances_recorded_at
 * @property Carbon|null $cancelled_at
 * @property bool $subscriptions_enabled
 * @property Carbon|null $subscriptions_open_at
 * @property Carbon|null $subscriptions_close_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read EventType $type
 * @property-read Place|null $place
 * @property-read User|null $manager
 */
class Event extends Model
{
    use HasFactory, HasUuids;

    // `attendances_recorded_at` (posé par la saisie des présences) et `cancelled_at` (« Annuler l'événement ») ne sont pas
    // modifiables en masse
    protected $fillable = [
        'name', 'event_type_id', 'date_start', 'date_end', 'place_id', 'manager_id', 'dues_amount', 'subscriptions_enabled',
        'subscriptions_open_at', 'subscriptions_close_at',
    ];

    protected function casts(): array
    {
        return [
            'date_start'              => 'datetime',
            'date_end'                => 'datetime',
            'dues_amount'             => 'integer',
            'attendances_recorded_at' => 'datetime',
            'cancelled_at'            => 'datetime',
            'subscriptions_enabled'   => 'boolean',
            'subscriptions_open_at'   => 'datetime',
            'subscriptions_close_at'  => 'datetime',
        ];
    }

    // L'UUID est généré à la création ; l'identifiant reste la clé primaire
    public function uniqueIds(): array
    {
        return ['uuid',];
    }

    // Comme le défaut de l'ancienne colonne `type` (KAN-12) : un événement créé sans type est un « Événement particulier »
    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->event_type_id ??= EventType::query()->where('code', EventTypeCode::Other->value)->value('id');
        });
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(EventType::class, 'event_type_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(EventSubscription::class);
    }

    // Invités des inscriptions (KAN-119) : ceux des inscriptions en cours, une inscription annulée perdant les siens
    public function subscriptionGuests(): HasMany
    {
        return $this->hasMany(EventSubscriptionGuest::class);
    }

    // Présences des externes (KAN-121), à part de celles des membres : jamais dans les classements
    public function externalChecks(): HasMany
    {
        return $this->hasMany(EventExternalCheck::class);
    }

    // Paiements de la cotisation (KAN-120), annulés compris
    public function duesPayments(): HasMany
    {
        return $this->hasMany(EventDuesPayment::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(EventCheck::class);
    }

    // Fin de l'événement : sa date de fin, ou, sans elle, la fin de son jour à l'heure de la chorale
    public function endsAt(): Carbon
    {
        return $this->date_end ?? $this->date_start->copy()
            ->setTimezone(config('kantica.timezone'))
            ->endOfDay()
            ->setTimezone(config('app.timezone'));
    }

    public function status(?Carbon $now = null): EventStatus
    {
        $now ??= now();

        return match (true) {
            $this->cancelled_at !== null     => EventStatus::Cancelled,
            $this->date_start->greaterThan($now) => EventStatus::Upcoming,
            $this->endsAt()->lessThan($now)  => EventStatus::Finished,
            default                          => EventStatus::Ongoing,
        };
    }

    // Clôture des inscriptions (KAN-119) : la date fixée, ou le début de l'événement ; jamais après ce début, même si le début a
    // été avancé depuis
    public function subscriptionsCloseAt(): Carbon
    {
        $closeAt = $this->subscriptions_close_at;

        return $closeAt !== null && $closeAt->lessThan($this->date_start) ? $closeAt : $this->date_start;
    }

    public function subscriptionsStatus(?Carbon $now = null): SubscriptionsStatus
    {
        $now ??= now();

        return match (true) {
            !$this->subscriptions_enabled => SubscriptionsStatus::None,
            $this->cancelled_at !== null, !$now->lessThan($this->subscriptionsCloseAt()) => SubscriptionsStatus::Closed,
            $this->subscriptions_open_at?->greaterThan($now) === true => SubscriptionsStatus::Planned,
            default => SubscriptionsStatus::Open,
        };
    }
}
