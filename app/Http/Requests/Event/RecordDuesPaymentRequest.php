<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\DuesPaymentDTO;
use App\Support\Ariary;
use App\Support\ChoirTime;
use Illuminate\Foundation\Http\FormRequest;

/**
 * « Enregistrer un paiement » (KAN-120) : la personne qui paie (`member_id`, identifiant de son compte), le montant en
 * ariary (entier, de 1 à 10 000 000), la date du paiement (« 2026-12-05 », jamais après le jour de la chorale) et un
 * commentaire facultatif. Que la personne soit inscrite, que l'événement demande une cotisation et que le montant ne
 * dépasse pas son reste à payer : contrôlé par l'action, dans la transaction qui écrit le paiement.
 */
class RecordDuesPaymentRequest extends FormRequest
{
    public const int MAX_AMOUNT = 10_000_000;

    public const int MAX_COMMENT = 500;

    // La route contrôle déjà le droit « suivre les cotisations »
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Comme les identifiants des routes (18 chiffres) : au-delà, la comparaison finirait en erreur 500 sous PostgreSQL
            'member_id' => ['required', 'bail', 'integer', 'min:1', 'max:999999999999999999',],
            'amount'    => ['required', 'bail', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT,],
            'paid_on'   => ['required', 'bail', 'date_format:Y-m-d', 'before_or_equal:'.ChoirTime::today(),],
            'comment'   => ['nullable', 'string', 'max:'.self::MAX_COMMENT,],
        ];
    }

    public function messages(): array
    {
        return [
            'member_id.required'      => 'Choisissez la personne qui paie.',
            'member_id.integer'       => 'La personne qui paie doit être désignée par l\'identifiant de son compte.',
            // Hors de ces bornes, aucun compte ne porte cet identifiant
            'member_id.min'           => 'Cette personne n\'est pas inscrite à l\'événement.',
            'member_id.max'           => 'Cette personne n\'est pas inscrite à l\'événement.',
            'amount.required'         => 'Le montant du paiement est obligatoire.',
            'amount.integer'          => 'Le montant doit être un nombre entier d\'ariary.',
            'amount.min'              => 'Le montant doit être d\'au moins '.Ariary::format(1).'.',
            'amount.max'              => 'Le montant ne peut pas dépasser '.Ariary::format(self::MAX_AMOUNT).'.',
            'paid_on.required'        => 'La date du paiement est obligatoire.',
            'paid_on.date_format'     => 'La date du paiement n\'est pas valide.',
            'paid_on.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
            'comment.string'          => 'Le commentaire doit être un texte.',
            'comment.max'             => 'Le commentaire ne doit pas dépasser '.self::MAX_COMMENT.' caractères.',
        ];
    }

    public function toDTO(): DuesPaymentDTO
    {
        $comment = $this->validated('comment');

        return new DuesPaymentDTO(
            eventId: (int) $this->route('event'),
            memberId: (int) $this->validated('member_id'),
            amount: (int) $this->validated('amount'),
            paidOn: $this->validated('paid_on'),
            comment: filled($comment) ? $comment : null,
            recordedBy: (int) $this->user()->id,
        );
    }
}
