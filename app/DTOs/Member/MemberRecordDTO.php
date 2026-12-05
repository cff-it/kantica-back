<?php

namespace App\DTOs\Member;

use App\Support\PartialDate;

// Fiche de recensement complète d'un membre, telle que le bureau la modifie (écran « Modifier la fiche ») : seuls le nom et
// le prénom sont obligatoires
class MemberRecordDTO
{
    public function __construct(
        public readonly string $lastName,
        public readonly string $firstName,
        // Pupitre (S, A, T, B), null sans pupitre
        public readonly ?string $voiceGroup,
        // Type de voix (KAN-116 ; ancienne voix précise S1, A2…) ; `voiceProvided` à false : la clé est absente du payload, le
        // type reste inchangé tant que le pupitre ne change pas
        public readonly ?string $voice,
        public readonly bool $voiceProvided,
        public readonly ?string $phone,
        public readonly ?PartialDate $birthDate,
        public readonly ?string $birthPlace,
        public readonly ?string $address,
        public readonly ?string $socialPseudo,
        public readonly ?string $registrationNumber,
        public readonly ?PartialDate $adhesionDate,
        public readonly ?PartialDate $engagementDate,
        public readonly ?string $engagementPlace,
        // Sacrement sans date ni lieu : null
        public readonly ?MemberSacramentDTO $baptism,
        public readonly ?MemberSacramentDTO $firstCommunion,
        public readonly ?MemberSacramentDTO $confirmation,
        public readonly ?MemberMarriageDTO $marriage,
        // Contact sans lien, nom ni numéro : null
        public readonly ?MemberEmergencyContactDTO $emergencyContact,
    ) {}
}
