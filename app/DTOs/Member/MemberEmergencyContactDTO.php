<?php

namespace App\DTOs\Member;

// Contact en cas d'urgence : un seul bloc de saisie (liens, noms et numéros en texte libre pour une ou plusieurs personnes),
// chaque partie pouvant manquer
class MemberEmergencyContactDTO
{
    /**
     * @param  list<string>  $relationships  Parents, Famille, Tuteur/Tutrice, Ami(e) proche... ; vide sans lien
     */
    public function __construct(
        public readonly array $relationships,
        public readonly ?string $name,
        public readonly ?string $phone,
    ) {}
}
