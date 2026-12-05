<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\EventDTO;
use App\Repositories\EventTypeRepository;
use App\Repositories\MemberRepository;
use App\Support\Ariary;
use App\Support\ChoirTime;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Champs d'un événement (KAN-12, KAN-117), à la création comme à la modification : type (un type de la liste, non masqué),
 * intitulé, début, fin facultative (après le début), lieu facultatif (un lieu de la liste) et responsable facultatif (un
 * membre de la liste de saisie des présences). Une date sans décalage (« 2026-12-05 17:00 ») se lit dans le fuseau de la
 * chorale (ChoirTime).
 *
 * Inscriptions (KAN-119) : `subscriptions_enabled` (l'événement en accepte), puis `subscriptions_open_at` (ouverture, vide :
 * tout de suite) et `subscriptions_close_at` (clôture, vide : au début de l'événement, jamais après), lues seulement quand
 * l'événement en accepte. Sans `subscriptions_enabled`, les deux dates sont ignorées (écran d'avant KAN-119).
 *
 * Cotisation (KAN-120) : `dues_amount`, montant par personne en ariary (entier, de 1 à 10 000 000 ; vide : pas de
 * cotisation). Elle se paie par inscrit : elle demande `subscriptions_enabled` dans la même requête (422 sinon), et
 * l'événement qui cesse d'accepter des inscriptions la perd. Sans la clé, la cotisation ne change pas (écran d'avant
 * KAN-120).
 */
abstract class EventRequest extends FormRequest
{
    // Comme les identifiants des routes (18 chiffres) : au-delà, `exists` finirait en erreur 500 sous PostgreSQL
    private const int MAX_ID = 999_999_999_999_999_999;

    // Type que l'événement porte déjà : masqué depuis, il reste accepté à la modification (null à la création)
    abstract protected function currentTypeId(): ?int;

    // Responsable actuel : sorti de la liste des membres depuis, il reste accepté à la modification (null à la création)
    abstract protected function currentManagerId(): ?int;

    // Responsable enregistré : celui envoyé, ou, à la création sans `manager_id`, le créateur
    abstract protected function managerId(): ?int;

    public function rules(): array
    {
        $id = ['bail', 'integer', 'min:1', 'max:'.self::MAX_ID,];

        return [
            'event_type_id' => ['required', ...$id, $this->selectableTypeRule(),],
            'name'          => ['required', 'string', 'max:255',],
            'date_start'    => ['required', 'date',],
            'date_end'      => ['nullable', 'bail', 'date', $this->endsAfterStartRule(),],
            'place_id'      => ['nullable', ...$id, Rule::exists('places', 'id'),],
            'manager_id'    => ['nullable', ...$id, $this->memberRule(),],
            // Inscriptions (KAN-119)
            'subscriptions_enabled'  => ['sometimes', 'boolean',],
            'subscriptions_open_at'  => ['nullable', 'bail', 'date', $this->opensBeforeCloseRule(),],
            'subscriptions_close_at' => ['nullable', 'bail', 'date', $this->closesBeforeStartRule(),],
            // Cotisation (KAN-120)
            'dues_amount'            => [
                'nullable', 'bail', 'integer', 'min:1', 'max:'.RecordDuesPaymentRequest::MAX_AMOUNT, $this->duesNeedSubscriptionsRule(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'event_type_id.required' => 'Le type de l\'événement est obligatoire.',
            'event_type_id.integer'  => 'Ce type d\'événement n\'existe pas.',
            'event_type_id.min'      => 'Ce type d\'événement n\'existe pas.',
            'event_type_id.max'      => 'Ce type d\'événement n\'existe pas.',
            'name.required'          => 'L\'intitulé de l\'événement est obligatoire.',
            'name.string'            => 'L\'intitulé de l\'événement doit être un texte.',
            'name.max'               => 'L\'intitulé ne doit pas dépasser 255 caractères.',
            'date_start.required'    => 'La date et l\'heure de début sont obligatoires.',
            'date_start.date'        => 'La date et l\'heure de début ne sont pas valides.',
            'date_end.date'          => 'La date et l\'heure de fin ne sont pas valides.',
            'place_id.*'             => 'Ce lieu n\'existe pas : choisissez-en un dans la liste.',
            'manager_id.*'           => 'Le responsable doit être un membre de la chorale.',
            'subscriptions_enabled.boolean' => 'Le choix des inscriptions doit être oui ou non.',
            'subscriptions_open_at.date'    => 'La date d\'ouverture des inscriptions n\'est pas valide.',
            'subscriptions_close_at.date'   => 'La date de clôture des inscriptions n\'est pas valide.',
            'dues_amount.integer'           => 'La cotisation doit être un nombre entier d\'ariary.',
            'dues_amount.min'               => 'La cotisation doit être d\'au moins '.Ariary::format(1).'.',
            'dues_amount.max'               => 'La cotisation ne peut pas dépasser '.Ariary::format(RecordDuesPaymentRequest::MAX_AMOUNT).'.',
        ];
    }

    public function toDTO(): EventDTO
    {
        $dateEnd = $this->validated('date_end');
        $placeId = $this->validated('place_id');

        return new EventDTO(
            name: $this->validated('name'),
            typeId: (int) $this->validated('event_type_id'),
            dateStart: ChoirTime::parse($this->validated('date_start')),
            dateEnd: filled($dateEnd) ? ChoirTime::parse($dateEnd) : null,
            placeId: $placeId === null ? null : (int) $placeId,
            managerId: $this->managerId(),
            subscriptionsEnabled: $this->has('subscriptions_enabled') ? $this->boolean('subscriptions_enabled') : null,
            subscriptionsOpenAt: $this->subscriptionDate('subscriptions_open_at'),
            subscriptionsCloseAt: $this->subscriptionDate('subscriptions_close_at'),
            duesAmount: $this->filled('dues_amount') ? (int) $this->validated('dues_amount') : null,
            duesAmountGiven: $this->has('dues_amount'),
        );
    }

    private function subscriptionDate(string $key): ?Carbon
    {
        $value = $this->validated($key);

        return filled($value) ? ChoirTime::parse($value) : null;
    }

    // Les inscriptions ne se règlent que si l'événement en accepte : sinon, leurs dates ne sont pas lues
    private function acceptsSubscriptions(): bool
    {
        return $this->has('subscriptions_enabled') && $this->boolean('subscriptions_enabled');
    }

    // Une cotisation se paie par inscrit (KAN-120) : elle demande des inscriptions
    private function duesNeedSubscriptionsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (!$this->acceptsSubscriptions()) {
                $fail('Une cotisation demande des inscriptions : activez les inscriptions ou retirez la cotisation.');
            }
        };
    }

    // L'ouverture précède la clôture : la date fixée, ou, sans elle, le début de l'événement
    private function opensBeforeCloseRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $close = $this->input('subscriptions_close_at');
            $end = filled($close) ? $close : $this->input('date_start');

            if (!$this->acceptsSubscriptions() || !is_string($value) || !$this->isReadableDate($end)) {
                return;
            }

            if (ChoirTime::parse($value)->greaterThanOrEqualTo(ChoirTime::parse($end))) {
                $fail(filled($close)
                    ? 'L\'ouverture des inscriptions doit précéder leur clôture.'
                    : 'L\'ouverture des inscriptions doit précéder le début de l\'événement.');
            }
        };
    }

    // La clôture vient au plus tard au début de l'événement (« clôture par défaut au début de l'événement »)
    private function closesBeforeStartRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $start = $this->input('date_start');

            if (!$this->acceptsSubscriptions() || !is_string($value) || !$this->isReadableDate($start)) {
                return;
            }

            if (ChoirTime::parse($value)->greaterThan(ChoirTime::parse($start))) {
                $fail('Les inscriptions doivent être closes au plus tard au début de l\'événement.');
            }
        };
    }

    // Une date absente ou illisible a sa propre erreur
    private function isReadableDate(mixed $value): bool
    {
        return is_string($value) && strtotime($value) !== false;
    }

    // Vrai si le compte est dans la liste de saisie des présences (actifs et en attente, sans le compte administrateur
    // originel), celle où l'on choisit le responsable
    protected function isMember(int $userId): bool
    {
        return in_array($userId, $this->container->make(MemberRepository::class)->attendeeIds(), true);
    }

    // La fin doit suivre le début, les deux lues comme à l'enregistrement (ChoirTime) : la règle `after` de Laravel les
    // comparerait telles quelles, et une date sans décalage mêlée à une date en UTC passerait avec une fin avant le début
    private function endsAfterStartRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $start = $this->input('date_start');

            // Début absent ou illisible : sa propre erreur suffit
            if (!is_string($value) || !is_string($start) || strtotime($start) === false) {
                return;
            }

            if (ChoirTime::parse($value)->lessThanOrEqualTo(ChoirTime::parse($start))) {
                $fail('La fin de l\'événement doit être après son début.');
            }
        };
    }

    // Un type masqué n'est plus proposé pour un événement, sauf celui que l'événement porte déjà
    private function selectableTypeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $typeId = (int) $value;

            if ($typeId !== $this->currentTypeId()
                && !$this->container->make(EventTypeRepository::class)->isSelectable($typeId)) {
                $fail('Ce type d\'événement n\'existe pas ou a été masqué.');
            }
        };
    }

    private function memberRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $userId = (int) $value;

            if ($userId !== $this->currentManagerId() && !$this->isMember($userId)) {
                $fail('Le responsable doit être un membre de la chorale.');
            }
        };
    }
}
