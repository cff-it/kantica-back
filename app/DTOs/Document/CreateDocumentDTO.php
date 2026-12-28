<?php

namespace App\DTOs\Document;

use Illuminate\Http\UploadedFile;

// Nouveau document : importé avec un fichier, rédigé sinon (`content` déjà contrôlé par DocumentContent, null : page vide)
class CreateDocumentDTO
{
    /**
     * @param  array<string, mixed>|null  $content
     */
    public function __construct(
        public readonly DocumentInfoDTO $info,
        public readonly ?array $content,
        public readonly ?UploadedFile $file,
        public readonly ?string $fileName,
        public readonly int $userId,
    ) {}
}
