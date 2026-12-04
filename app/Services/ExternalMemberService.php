<?php

namespace App\Services;

use App\Repositories\MemberRepository;
use Illuminate\Validation\ValidationException;

/**
 * Membre de rattachement d'un externe (KAN-115), contrôlé dans la transaction qui écrit l'externe et verrouillé en partage
 * jusqu'à la fin : un compte supprimé entre-temps donne un 422 plutôt qu'une clé étrangère vers une ligne disparue (erreur 500).
 * Seuls les membres de la liste de saisie des présences (actifs et en attente, sans le compte administrateur originel) peuvent
 * être choisis, comme pour une commission (KAN-114) ou les animateurs d'une messe (KAN-26).
 */
readonly class ExternalMemberService
{
    public const string UNKNOWN_MEMBER = 'Le membre de rattachement n\'existe pas ou ne fait pas partie de la chorale.';

    public function __construct(private MemberRepository $members) {}

    // Sans membre de rattachement (null), rien à contrôler
    public function lock(?int $memberId): void
    {
        if ($memberId !== null && !$this->members->lockAttendeeForShare($memberId)) {
            throw ValidationException::withMessages(['member_id' => [self::UNKNOWN_MEMBER,],]);
        }
    }
}
