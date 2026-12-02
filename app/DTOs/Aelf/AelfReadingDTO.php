<?php

namespace App\DTOs\Aelf;

// Une lecture du jour reçue de l'AELF (KAN-109), nettoyée : sa référence (« Is 40, 1-5.9-11 »), son titre (« « Préparez le
// chemin du Seigneur » » ; le refrain pour le psaume) et son texte (lignes et paragraphes gardés), chacun pouvant manquer
final readonly class AelfReadingDTO
{
    public function __construct(
        public ?string $reference,
        public ?string $title,
        public ?string $text,
    ) {}
}
