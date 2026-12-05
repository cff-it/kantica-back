<?php

namespace App\DTOs\Member;

// Nouveau membre ajouté par le bureau ou l'admin : l'email du compte (null sans adresse : ni connexion ni invitation) et sa
// fiche de recensement complète
class CreateMemberDTO
{
    public function __construct(
        public readonly ?string $mail,
        public readonly MemberRecordDTO $record,
    ) {}
}
