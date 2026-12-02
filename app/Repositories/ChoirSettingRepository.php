<?php

namespace App\Repositories;

use App\Models\ChoirSetting;
use App\Support\ChoirSettings;

class ChoirSettingRepository
{
    /**
     * Réglages de la chorale (KAN-106, KAN-109), complétés par les valeurs par défaut
     *
     * @return array{mass_time: string|null, aelf_zone: string}
     */
    public function all(): array
    {
        return ChoirSettings::withDefaults(
            ChoirSetting::query()->whereIn('key', ChoirSettings::KEYS)->pluck('value', 'key')->all(),
        );
    }

    // Heure habituelle des messes (« HH:MM ») ou null : proposée à la création d'une messe (KAN-106)
    public function massTime(): ?string
    {
        return $this->all()['mass_time'];
    }

    // Calendrier liturgique des lectures du jour (KAN-109) : `afrique` par défaut
    public function aelfZone(): string
    {
        return $this->all()['aelf_zone'];
    }

    /**
     * Enregistre les réglages envoyés, et eux seuls. Une seule requête par réglage, `INSERT … ON CONFLICT` : deux
     * enregistrements simultanés du même réglage passent l'un après l'autre (le dernier gagne), sans erreur sur la clé
     *
     * @param  array<string, mixed>  $changes
     */
    public function save(array $changes): void
    {
        if ($changes === []) {
            return;
        }

        // `upsert` ne passe pas par les conversions du modèle : la valeur est encodée ici. Celui du constructeur de
        // requêtes d'Eloquent pose les dates du modèle : `created_at` à la création, `updated_at` à chaque enregistrement
        ChoirSetting::query()->upsert(
            array_map(
                fn (string $key, mixed $value) => ['key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR),],
                array_keys($changes),
                array_values($changes),
            ),
            ['key',],
            ['value',],
        );
    }
}
