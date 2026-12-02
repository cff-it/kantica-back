<?php

namespace App\Support;

// Réglages de la chorale (KAN-106, KAN-109), communs à tous : `mass_time`, l'heure habituelle des messes (« HH:MM », ou null
// tant qu'elle n'est pas réglée), proposée à la création d'une messe ; `aelf_zone`, le calendrier liturgique des lectures du
// jour reçues de l'AELF (`afrique` par défaut, décision du cadrage du lot 6). Seules ces clés existent : une valeur rangée sous
// une autre clé est ignorée à la lecture
final class ChoirSettings
{
    public const array KEYS = ['mass_time', 'aelf_zone',];

    // Calendriers de l'AELF (vérifiés le 2 décembre 2026 : chacun répond)
    public const array AELF_ZONES = ['afrique', 'belgique', 'canada', 'france', 'luxembourg', 'monaco', 'romain', 'suisse',];

    public const string DEFAULT_AELF_ZONE = 'afrique';

    /**
     * Réglages rangés, complétés par les valeurs par défaut
     *
     * @param  array<string, mixed>  $stored
     * @return array{mass_time: string|null, aelf_zone: string}
     */
    public static function withDefaults(array $stored): array
    {
        $massTime = $stored['mass_time'] ?? null;
        $zone = $stored['aelf_zone'] ?? null;

        // Une valeur rangée invalide (écriture hors de l'application) revient à sa valeur par défaut plutôt que de faire
        // échouer la lecture, comme les préférences d'un compte
        return [
            'mass_time' => is_string($massTime) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $massTime) === 1 ? $massTime : null,
            'aelf_zone' => in_array($zone, self::AELF_ZONES, true) ? $zone : self::DEFAULT_AELF_ZONE,
        ];
    }
}
