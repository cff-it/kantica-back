<?php

namespace App\DTOs\Document;

// Informations d'un document : titre, description, classement et événement lié (son UUID)
class DocumentInfoDTO
{
    public function __construct(
        public readonly string $title,
        public readonly ?string $description,
        public readonly int $categoryId,
        public readonly ?string $eventUuid,
    ) {}
}
