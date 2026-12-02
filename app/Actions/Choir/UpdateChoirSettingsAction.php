<?php

namespace App\Actions\Choir;

use App\Repositories\ChoirSettingRepository;

// Réglages de la chorale (KAN-106) : les clés envoyées remplacent les leurs, les autres restent ; la réponse est l'ensemble
// des réglages, complétés par les valeurs par défaut. Changer l'heure habituelle ne touche pas les messes déjà créées
readonly class UpdateChoirSettingsAction
{
    public function __construct(private ChoirSettingRepository $settings) {}

    /**
     * @param  array<string, mixed>  $changes
     * @return array{mass_time: string|null, aelf_zone: string}
     */
    public function __invoke(array $changes): array
    {
        $this->settings->save($changes);

        return $this->settings->all();
    }
}
