<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\MemberRecordDTO;

/**
 * Modification de la fiche de recensement complète d'un membre par le bureau ou l'admin (US-08, écran
 * « Modifier la fiche »). Champs et validations : voir MemberRecordRequest.
 *
 * Le PUT est complet : seuls le nom et le prénom sont obligatoires, et tout autre champ absent ou vide est effacé (pupitre,
 * dates, sacrements et contact d'urgence compris). Seule exception, le type de voix (KAN-116 ; ancienne voix précise S1,
 * A2…), qu'un écran d'avant KAN-116 n'envoie pas : sans clé `voice`, il reste inchangé tant que le pupitre ne change pas.
 *
 * L'email est celui du compte (identifiant de connexion) : il n'est pas modifiable ici. La photo non plus.
 */
class UpdateMemberProfileRequest extends MemberRecordRequest
{
    public function toDTO(): MemberRecordDTO
    {
        return $this->record();
    }
}
