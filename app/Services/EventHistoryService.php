<?php

namespace App\Services;

use App\DTOs\Event\SubscriptionDTO;
use App\DTOs\Event\SubscriptionStateDTO;
use App\Enums\EventHistoryType;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Models\External;
use App\Models\User;
use App\Repositories\EventHistoryRepository;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use App\Repositories\ExternalRepository;
use App\Repositories\MemberRepository;
use App\Support\Ariary;
use App\Support\MemberSortKey;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Historique des modifications d'un événement (KAN-123, lot 8, décision Q28) : les actions qui changent une inscription, un
 * paiement de cotisation ou les présences y écrivent une ligne, dans leur transaction, après le changement. Qui (l'auteur),
 * quand, quoi (la personne concernée, puis chaque valeur avant et après), en textes figés à l'écriture : noms, montants et
 * dates ne bougent plus si un compte est renommé ou un externe supprimé. Une valeur qui n'existait pas avant a `old` à null ;
 * une modification qui ne change rien n'écrit rien.
 */
class EventHistoryService
{
    private const string NO_REASON = 'Sans motif';

    private const string NO_MESSAGE = 'Sans message';

    private const string NO_GUEST = 'Aucun invité';

    private const string PRESENT = 'Présent';

    private const string ABSENT = 'Absent';

    public function __construct(
        private readonly EventHistoryRepository $history,
        private readonly EventRepository $events,
        private readonly EventSubscriptionRepository $subscriptions,
        private readonly ExternalRepository $externals,
        private readonly MemberRepository $members,
    ) {}

    // Inscription telle qu'elle est avant d'être modifiée ou annulée
    public function subscriptionState(EventSubscription $subscription): SubscriptionStateDTO
    {
        $guests = $this->subscriptions->guestsOf($subscription);

        return new SubscriptionStateDTO(
            active: $subscription->cancelled_at === null,
            reason: $subscription->reason?->label(),
            message: $subscription->message,
            guestIds: $guests->pluck('id')->map(intval(...))->sort()->values()->all(),
            guests: $this->externalNames($guests),
        );
    }

    /**
     * « S'inscrire » ou « Modifier mon inscription » (KAN-119), par le membre lui-même : nouvelle inscription, reprise après
     * une annulation, ou modification (seulement ce qui change).
     */
    public function recordSubscriptionSaved(SubscriptionDTO $dto, ?SubscriptionStateDTO $before, Carbon $at): void
    {
        $guests = $this->externals->findMany($dto->guestIds);
        $after = new SubscriptionStateDTO(
            active: true,
            reason: $dto->reason?->label(),
            message: $dto->message,
            guestIds: collect($dto->guestIds)->map(intval(...))->sort()->values()->all(),
            guests: $this->externalNames($guests),
        );

        if ($before === null || !$before->active) {
            $this->write($dto->eventId, $before === null
                ? EventHistoryType::SubscriptionCreated
                : EventHistoryType::SubscriptionResumed, $dto->userId, $dto->userId, $this->newSubscriptionLines($after), $at);

            return;
        }

        $lines = $this->changedSubscriptionLines($before, $after);

        if ($lines !== []) {
            $this->write($dto->eventId, EventHistoryType::SubscriptionUpdated, $dto->userId, $dto->userId, $lines, $at);
        }
    }

    // « Annuler mon inscription » (KAN-119) : le message laissé au responsable, et les invités libérés
    public function recordSubscriptionCancelled(
        int $eventId,
        int $memberId,
        SubscriptionStateDTO $before,
        string $message,
        Carbon $at,
    ): void {
        $lines = [$this->line('Message d\'annulation', null, $message),];

        if ($before->guests !== null) {
            $lines[] = $this->line('Invités', $before->guests, self::NO_GUEST);
        }

        $this->write($eventId, EventHistoryType::SubscriptionCancelled, $memberId, $memberId, $lines, $at);
    }

    // « Enregistrer un paiement » (KAN-120) : montant, jour du paiement et commentaire
    public function recordPaymentRecorded(EventDuesPayment $payment, int $authorId): void
    {
        $lines = [
            $this->line('Montant', null, Ariary::format($payment->amount)),
            $this->line('Date du paiement', null, $this->day($payment->paid_on)),
        ];

        if ($payment->comment !== null) {
            $lines[] = $this->line('Commentaire', null, $payment->comment);
        }

        $this->write(
            $payment->event_id,
            EventHistoryType::PaymentRecorded,
            $authorId,
            $payment->user_id,
            $lines,
            $payment->created_at,
        );
    }

    // « Annuler ce paiement » (KAN-120) : le paiement reste, annulé
    public function recordPaymentCancelled(EventDuesPayment $payment, int $authorId, Carbon $at): void
    {
        $label = 'Paiement de '.Ariary::format($payment->amount).' du '.$this->day($payment->paid_on);

        $this->write(
            $payment->event_id,
            EventHistoryType::PaymentCancelled,
            $authorId,
            $payment->user_id,
            [$this->line($label, 'Enregistré', 'Annulé'),],
            $at,
        );
    }

    /**
     * Saisie des présences (KAN-12, KAN-121) : les personnes qui changent, membres puis externes, chacun par nom. La première
     * saisie s'écrit toujours, même à 0 présent (elle fait passer l'événement en « Déjà saisis ») ; une correction, seulement
     * si quelqu'un change.
     *
     * @param  list<int>  $addedMemberIds
     * @param  list<int>  $removedMemberIds
     * @param  list<int>  $addedExternalIds
     * @param  list<int>  $removedExternalIds
     */
    public function recordAttendances(
        int $eventId,
        bool $firstTime,
        array $addedMemberIds,
        array $removedMemberIds,
        array $addedExternalIds,
        array $removedExternalIds,
        int $authorId,
        Carbon $at,
    ): void {
        $changed = [...$addedMemberIds, ...$removedMemberIds, ...$addedExternalIds, ...$removedExternalIds,];

        if (!$firstTime && $changed === []) {
            return;
        }

        $before = $firstTime ? null : self::ABSENT;
        $lines = [];

        foreach ($this->members->findWithFirstnames([...$addedMemberIds, ...$removedMemberIds,])->sortBy(fn (User $member) => MemberSortKey::of($member)) as $member) {
            $lines[] = in_array($member->id, $addedMemberIds, true)
                ? $this->line($this->memberName($member), $before, self::PRESENT)
                : $this->line($this->memberName($member), self::PRESENT, self::ABSENT);
        }

        foreach ($this->externals->findMany([...$addedExternalIds, ...$removedExternalIds,]) as $external) {
            $label = $this->externalName($external).' (externe)';
            $lines[] = in_array($external->id, $addedExternalIds, true)
                ? $this->line($label, $before, self::PRESENT)
                : $this->line($label, self::PRESENT, self::ABSENT);
        }

        $this->write(
            $eventId,
            $firstTime ? EventHistoryType::AttendancesRecorded : EventHistoryType::AttendancesCorrected,
            $authorId,
            null,
            $lines,
            $at,
        );
    }

    /**
     * Événements où l'externe figure (invité ou présent), verrouillés : à appeler avant de verrouiller l'externe pour le
     * supprimer. Une inscription et une saisie des présences verrouillent l'événement, puis les externes qu'elles citent ;
     * l'historique de chacun de ces événements reçoit une ligne de la suppression, et l'écrire en tenant déjà l'externe
     * mettrait les deux transactions en impasse sous PostgreSQL (l'une tient l'événement, l'autre l'externe). Un événement
     * où l'externe arrive entre cette lecture et son verrou reçoit tout de même sa ligne.
     */
    public function lockEventsOfExternal(int $externalId): void
    {
        $this->events->lockManyForUpdate([
            ...$this->subscriptions->eventIdsHostingExternal($externalId),
            ...$this->events->eventIdsWithExternalPresent($externalId),
        ]);
    }

    /**
     * Suppression d'un externe (KAN-115) : il quitte les invités et les présents des événements où il figurait. Une ligne par
     * événement, à son nom, pour que l'historique dise pourquoi une inscription a perdu un invité. À appeler avant la
     * suppression, les événements verrouillés (`lockEventsOfExternal`), puis l'externe. Ses événements sont relus ici, et
     * c'est cette lecture qui fait foi : l'externe verrouillé, aucune inscription ni saisie des présences ne peut plus le
     * citer ; celle de `lockEventsOfExternal` ne sert qu'à prendre les verrous dans le bon ordre (revue de la PR).
     */
    public function recordExternalDeleted(External $external, int $authorId, Carbon $at): void
    {
        $name = $this->externalName($external);
        $lines = [];

        foreach ($this->subscriptions->hostingExternal($external->id) as $subscription) {
            $guests = $subscription->guests;
            $lines[$subscription->event_id][] = $this->line(
                'Invités de '.$this->memberName($subscription->user),
                $this->externalNames($guests),
                $this->externalNames($guests->reject(fn (External $guest) => $guest->id === $external->id)) ?? self::NO_GUEST,
            );
        }

        foreach ($this->events->eventIdsWithExternalPresent($external->id) as $eventId) {
            $lines[$eventId][] = $this->line('Présence', 'Enregistrée', 'Retirée');
        }

        if ($lines === []) {
            return;
        }

        ksort($lines);
        // Lu une fois pour tous les événements (revue de la PR)
        $author = $this->authorName($authorId);

        foreach ($lines as $eventId => $eventLines) {
            $this->history->create($eventId, EventHistoryType::ExternalDeleted, $authorId, $author, $name, $eventLines, $at);
        }
    }

    /**
     * @param  list<array{label: string, old: string|null, new: string}>  $lines
     */
    private function write(int $eventId, EventHistoryType $type, int $authorId, ?int $memberId, array $lines, Carbon $at): void
    {
        $people = $this->members->findWithFirstnames(array_values(array_unique(array_filter([$authorId, $memberId,]))))
            ->keyBy('id');
        $member = $memberId === null ? null : $people->get($memberId);

        $this->history->create(
            $eventId,
            $type,
            $authorId,
            $this->authorNameOf($people->get($authorId)),
            $member instanceof User ? $this->memberName($member) : null,
            $lines,
            $at,
        );
    }

    /**
     * @return list<array{label: string, old: string|null, new: string}>
     */
    private function newSubscriptionLines(SubscriptionStateDTO $after): array
    {
        return array_values(array_filter([
            $after->reason === null ? null : $this->line('Motif', null, $after->reason),
            $after->message === null ? null : $this->line('Message', null, $after->message),
            $after->guests === null ? null : $this->line('Invités', null, $after->guests),
        ]));
    }

    /**
     * @return list<array{label: string, old: string|null, new: string}>
     */
    private function changedSubscriptionLines(SubscriptionStateDTO $before, SubscriptionStateDTO $after): array
    {
        $lines = [];

        if ($before->reason !== $after->reason) {
            $lines[] = $this->line('Motif', $before->reason ?? self::NO_REASON, $after->reason ?? self::NO_REASON);
        }

        if ($before->message !== $after->message) {
            $lines[] = $this->line('Message', $before->message ?? self::NO_MESSAGE, $after->message ?? self::NO_MESSAGE);
        }

        if ($before->guestIds !== $after->guestIds) {
            $lines[] = $this->line('Invités', $before->guests ?? self::NO_GUEST, $after->guests ?? self::NO_GUEST);
        }

        return $lines;
    }

    /**
     * @return array{label: string, old: string|null, new: string}
     */
    private function line(string $label, ?string $old, string $new): array
    {
        return ['label' => $label, 'old' => $old, 'new' => $new,];
    }

    private function authorName(int $authorId): string
    {
        return $this->authorNameOf($this->members->findWithFirstnames([$authorId,])->first());
    }

    private function authorNameOf(?User $author): string
    {
        return $author === null ? 'Compte inconnu' : $this->memberName($author);
    }

    private function memberName(User $member): string
    {
        $name = trim($member->firstnames->pluck('first_name')->implode(' ').' '.$member->last_name);

        return $name === '' ? 'Nom non renseigné' : $name;
    }

    private function externalName(External $external): string
    {
        return trim($external->first_name.' '.$external->last_name);
    }

    /**
     * Noms des externes dans l'ordre reçu (« Nirina Rabe, Feno Rabe »), null s'il n'y en a aucun.
     *
     * @param  Collection<int, External>  $externals
     */
    private function externalNames(Collection $externals): ?string
    {
        return $externals->isEmpty() ? null : $externals->map(fn (External $external) => $this->externalName($external))->implode(', ');
    }

    // Jour d'un paiement : « 1er décembre 2026 », « 5 décembre 2026 » (date sans heure, sans changement de fuseau)
    private function day(CarbonInterface $date): string
    {
        $day = $date->copy()->locale('fr')->isoFormat('D MMMM YYYY');

        return $date->day === 1 ? '1er'.substr($day, 1) : $day;
    }
}
