<?php

namespace App\DTOs\Event;

// Lieu d'un événement (KAN-117) : sans `id`, il est ajouté. Latitude et longitude vont ensemble
class PlaceDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly ?string $address,
        public readonly ?float $latitude,
        public readonly ?float $longitude,
    ) {}

    /**
     * @return array{name: string, address: string|null, latitude: float|null, longitude: float|null}
     */
    public function attributes(): array
    {
        return [
            'name'      => $this->name,
            'address'   => $this->address,
            'latitude'  => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
