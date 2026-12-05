<?php

namespace Database\Factories;

use App\Enums\EventTypeCode;
use App\Models\Event;
use App\Models\Place;
use App\Repositories\EventTypeRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Les types de départ (`EventTypeCode`) sont posés par la migration des types (KAN-117) : la fabrique les retrouve par leur
 * code. Un événement de la fabrique est une répétition, sans lieu ni responsable.
 *
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name'          => 'Répétition',
            'event_type_id' => fn () => self::typeId(EventTypeCode::Repetition),
            'date_start'    => now()->addDays(7)->setTime(17, 0),
        ];
    }

    public function ofType(EventTypeCode $type, string $name): static
    {
        return $this->state(['event_type_id' => fn () => self::typeId($type), 'name' => $name,]);
    }

    public function startingAt(Carbon|string $dateStart): static
    {
        return $this->state(['date_start' => $dateStart,]);
    }

    // Lieu de l'événement, créé s'il n'existe pas encore sous ce nom
    public function at(string $place): static
    {
        return $this->state(['place_id' => fn () => Place::query()->firstOrCreate(['name' => $place,])->id,]);
    }

    // Présences saisies (« Déjà saisis ») : le champ, et non le nombre de présences, fait foi
    public function recorded(Carbon|string|null $at = null): static
    {
        return $this->state(['attendances_recorded_at' => $at ?? now(),]);
    }

    // « Annuler l'événement » (KAN-117)
    public function cancelled(Carbon|string|null $at = null): static
    {
        return $this->state(['cancelled_at' => $at ?? now(),]);
    }

    // Inscriptions acceptées (KAN-119), ouvertes dès `$openAt` (tout de suite sans elle) et jusqu'à `$closeAt` (le début de
    // l'événement sans elle)
    public function withSubscriptions(Carbon|string|null $openAt = null, Carbon|string|null $closeAt = null): static
    {
        return $this->state([
            'subscriptions_enabled'  => true,
            'subscriptions_open_at'  => $openAt,
            'subscriptions_close_at' => $closeAt,
        ]);
    }

    public static function typeId(EventTypeCode $type): int
    {
        return (int) app(EventTypeRepository::class)->idForCode($type);
    }
}
