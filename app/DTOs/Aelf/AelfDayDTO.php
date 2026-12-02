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

    /**
     * Forme rangée en cache (AelfService) : des tableaux, le cache ne relisant pas d'objets (`serializable_classes`)
     *
     * @return array{name: string|null, readings: array<string, array{reference: string|null, title: string|null, text: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'name'     => $this->name,
            'readings' => array_map(
                fn (AelfReadingDTO $reading) => ['reference' => $reading->reference, 'title' => $reading->title, 'text' => $reading->text,],
                $this->readings,
            ),
        ];
    }

    /**
     * @param  array{name?: string|null, readings?: array<string, array{reference?: string|null, title?: string|null, text?: string|null}>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? null,
            readings: array_map(
                fn (array $reading) => new AelfReadingDTO($reading['reference'] ?? null, $reading['title'] ?? null, $reading['text'] ?? null),
                $data['readings'] ?? [],
            ),
        );
    }
}
