<?php

namespace App\Actions\Choir;

use App\Repositories\ChoirSettingRepository;

// Réglages de la chorale (KAN-106), complétés par les valeurs par défaut
readonly class ShowChoirSettingsAction
{
    public function __construct(private ChoirSettingRepository $settings) {}

    /**
     * @return array{mass_time: string|null, aelf_zone: string}
     */
    public function __invoke(): array
    {
        return $this->settings->all();
    }
}
