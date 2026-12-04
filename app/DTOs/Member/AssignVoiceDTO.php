<?php

namespace App\DTOs\Member;

use App\Enums\VoicePart;

class AssignVoiceDTO
{
    public function __construct(
        public readonly int $memberId,
        // Pupitre (S, A, T, B)
        public readonly VoicePart $voice,
        // Type de voix dans ce pupitre (KAN-116), par son nom, ou null ; `typeProvided` à false : la clé est absente, le type
        // reste tant que le pupitre ne change pas
        public readonly ?string $type = null,
        public readonly bool $typeProvided = false,
    ) {}
}
