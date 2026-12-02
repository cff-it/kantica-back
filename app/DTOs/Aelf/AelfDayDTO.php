<?php

namespace App\DTOs\Aelf;

// Un jour liturgique selon l'AELF (KAN-109) : le nom proposé pour la messe (« 2e dimanche de l'Avent », « Mercredi de la 1re
// semaine de l'Avent »), ou null, et les lectures de la messe du jour, par lecture (`lecture_1`, `psaume`, `lecture_2`,
// `acclamation`, `evangile`) ; une lecture absente ce jour-là (2e lecture d'un jour de semaine) n'y est pas
final readonly class AelfDayDTO
{
    /**
     * @param  array<string, AelfReadingDTO>  $readings
     */
    public function __construct(
        public ?string $name,
        public array $readings,
    ) {}
}
