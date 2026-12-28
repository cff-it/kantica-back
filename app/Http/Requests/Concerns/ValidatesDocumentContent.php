<?php

namespace App\Http\Requests\Concerns;

use App\Support\DocumentContent;
use Closure;
use InvalidArgumentException;

// Contenu d'un document rédigé (`content`, JSON de l'éditeur) : contrôlé et nettoyé par DocumentContent, 1 Mo au plus
trait ValidatesDocumentContent
{
    private const int MAX_CONTENT_BYTES = 1048576;

    /** @var array<string, mixed>|null */
    private ?array $cleanContent = null;

    protected function contentRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (!is_array($value)) {
                return;
            }

            try {
                $this->cleanContent = DocumentContent::clean($value);
            } catch (InvalidArgumentException) {
                $fail('Le contenu du document est illisible.');

                return;
            }

            if (strlen((string) json_encode($this->cleanContent)) > self::MAX_CONTENT_BYTES) {
                $fail('Ce document est trop long : partagez-le en plusieurs documents.');
            }
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function cleanContent(): ?array
    {
        return $this->cleanContent;
    }
}
