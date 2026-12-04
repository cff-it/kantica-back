<?php

namespace App\DTOs\Member;

use App\Enums\VoicePart;

// Un type de voix saisi par l'admin (KAN-116) : son pupitre à l'ajout, ou le type renommé (`id`), et son nom
class VoiceTypeDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?VoicePart $voiceGroup,
        public readonly string $name,
    ) {}
}
