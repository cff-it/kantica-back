<?php

namespace App\DTOs\Mass;

use App\Enums\LiturgicalCycle;
use Carbon\CarbonImmutable;

/**
 * Champs d'une messe saisis à la création, à la duplication et à la modification (KAN-21) : date, nom liturgique et cycle ;
 * heure et « Messe dominicale » (KAN-106), facultatives.
 *
 * @param  bool  $setsTime  la requête porte `time` ; sinon l'heure vient d'ailleurs (réglage de la chorale à la création,
 *                          messe source à la duplication) ou reste inchangée (modification)
 * @param  string|null  $time  heure « HH:MM » posée quand `setsTime` ; null : sans heure
 * @param  bool|null  $isSundayMass  « Messe dominicale » ; null quand la requête ne la porte pas
 */
class MassDTO
{
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $liturgicalName,
        public readonly LiturgicalCycle $cycle,
        public readonly bool $setsTime = false,
        public readonly ?string $time = null,
        public readonly ?bool $isSundayMass = null,
    ) {}
}
