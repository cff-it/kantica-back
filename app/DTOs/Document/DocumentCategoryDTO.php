<?php

namespace App\DTOs\Document;

// Catégorie de documents : sans `id`, elle est ajoutée
class DocumentCategoryDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
    ) {}
}
