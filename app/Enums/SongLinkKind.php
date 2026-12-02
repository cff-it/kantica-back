<?php

namespace App\Enums;

// Type d'un lien de chant (KAN-100), déduit de son adresse (décision du cadrage) : YouTube (youtube.com, youtu.be et leurs
// sous-domaines) ou autre. `typeName()` donne le nom de la ligne de `link_types`
enum SongLinkKind: string
{
    case YouTube = 'youtube';
    case Other = 'autre';

    private const array YOUTUBE_HOSTS = ['youtube.com', 'youtu.be', 'youtube-nocookie.com',];

    public static function fromUrl(string $url): self
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach (self::YOUTUBE_HOSTS as $youtube) {
            if ($host === $youtube || str_ends_with($host, '.'.$youtube)) {
                return self::YouTube;
            }
        }

        return self::Other;
    }

    public static function fromTypeName(?string $name): self
    {
        return $name === 'YouTube' ? self::YouTube : self::Other;
    }

    public function typeName(): string
    {
        return match ($this) {
            self::YouTube => 'YouTube',
            self::Other   => 'Autre',
        };
    }
}
