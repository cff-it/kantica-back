<?php

namespace App\DTOs\Mass;

// Fichier produit en mémoire (PPTX d'une messe, KAN-19) : nom proposé au téléchargement, type et contenu
class GeneratedFileDTO
{
    public function __construct(
        public readonly string $filename,
        public readonly string $mimeType,
        public readonly string $content,
    ) {}
}
