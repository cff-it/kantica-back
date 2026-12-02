<?php

namespace App\Support;

use App\DTOs\Aelf\AelfDayDTO;
use App\DTOs\Aelf\AelfReadingDTO;
use App\Enums\MassReading;
use Illuminate\Support\Str;

/**
 * Lecture d'une réponse de l'AELF (`/v1/messes/{date}/{calendrier}`, KAN-109) : le nom proposé pour la messe et les lectures
 * de la messe du jour.
 *
 * - **Messe retenue** : un jour peut en avoir plusieurs (Noël : veille au soir, nuit, aurore, jour ; Pâques : veillée et jour).
 *   La « Messe du jour » l'emporte, sinon la première qui a des lectures. Les autres se saisissent à la main.
 * - **Lectures** : la première de chaque type (une 2e lecture ou un Évangile au choix, forme longue ou brève : la première).
 *   Le psaume (ou un cantique qui en tient lieu) porte son refrain en titre ; sa référence reçoit « Ps » quand l'AELF ne
 *   l'écrit pas (« 84 (85), 9ab… »). L'acclamation est le verset de l'Évangile (« Alléluia. … »), avec sa référence. Une
 *   lecture et l'Évangile commencent par leur introduction (« Lecture du livre du prophète Isaïe »).
 * - **Nom** : celui du jour liturgique (« 2ème Dimanche de l'Avent (semaine II du Psautier) » devient « 2e dimanche de
 *   l'Avent »), ou, un jour de semaine sans fête (« de la férie »), le jour et la semaine (« Mercredi de la 1re semaine de
 *   l'Avent »). Ordinaux écrits « 1re », « 2e » ; mention du psautier retirée.
 */
final class AelfDay
{
    private const int REFERENCE_MAX = 255;

    // Les lectures copiées, par type de l'AELF (la première trouvée de chaque type)
    private const array READING_TYPES = [
        'lecture_1' => MassReading::FirstReading,
        'lecture_2' => MassReading::SecondReading,
        'evangile'  => MassReading::Gospel,
    ];

    private const array PSALM_TYPES = ['psaume', 'cantique',];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): AelfDayDTO
    {
        $informations = is_array($payload['informations'] ?? null) ? $payload['informations'] : [];
        $mass = self::mainMass(is_array($payload['messes'] ?? null) ? $payload['messes'] : []);

        return new AelfDayDTO(
            name: self::name($informations),
            readings: $mass === null ? [] : self::readings($mass),
        );
    }

    /**
     * @param  array<int, mixed>  $masses
     * @return list<array<string, mixed>>|null les lectures de la messe retenue
     */
    private static function mainMass(array $masses): ?array
    {
        $withReadings = array_values(array_filter(
            $masses,
            fn (mixed $mass) => is_array($mass) && is_array($mass['lectures'] ?? null) && $mass['lectures'] !== [],
        ));

        foreach ($withReadings as $mass) {
            if (is_string($mass['nom'] ?? null) && str_contains(Str::lower($mass['nom']), 'du jour')) {
                return array_values(array_filter($mass['lectures'], 'is_array'));
            }
        }

        return $withReadings === [] ? null : array_values(array_filter($withReadings[0]['lectures'], 'is_array'));
    }

    /**
     * @param  list<array<string, mixed>>  $readings
     * @return array<string, AelfReadingDTO>
     */
    private static function readings(array $readings): array
    {
        $result = [];

        foreach ($readings as $reading) {
            $type = $reading['type'] ?? null;

            if (in_array($type, self::PSALM_TYPES, true) && !isset($result[MassReading::Psalm->value])) {
                $reference = AelfText::line($reading['ref'] ?? null);
                $result[MassReading::Psalm->value] = new AelfReadingDTO(
                    reference: $type === 'psaume' && $reference !== null && preg_match('/^\d/', $reference) === 1
                        ? 'Ps '.$reference
                        : $reference,
                    title: AelfText::clean($reading['refrain_psalmique'] ?? null),
                    text: AelfText::clean($reading['contenu'] ?? null),
                );

                continue;
            }

            $kind = is_string($type) ? (self::READING_TYPES[$type] ?? null) : null;

            if ($kind === null || isset($result[$kind->value])) {
                continue;
            }

            $result[$kind->value] = self::reading($reading);

            if ($kind === MassReading::Gospel && !isset($result[MassReading::Acclamation->value])) {
                $verse = AelfText::clean($reading['verset_evangile'] ?? null);

                if ($verse !== null) {
                    $result[MassReading::Acclamation->value] = new AelfReadingDTO(
                        reference: AelfText::line($reading['ref_verset'] ?? null),
                        title: null,
                        text: $verse,
                    );
                }
            }
        }

        // Une référence tient dans sa colonne (`mass_parts.reference`, 255 caractères) : une réponse anormale de l'AELF ne fait
        // pas échouer l'écriture (revue de la PR). Titre et texte sont des colonnes `text`, sans limite
        $result = array_map(
            fn (AelfReadingDTO $reading) => $reading->reference === null || mb_strlen($reading->reference) <= self::REFERENCE_MAX
                ? $reading
                : new AelfReadingDTO(mb_substr($reading->reference, 0, self::REFERENCE_MAX), $reading->title, $reading->text),
            $result,
        );

        // Une lecture sans rien (ni référence, ni titre, ni texte) ne remplit rien
        return array_filter(
            $result,
            fn (AelfReadingDTO $reading) => $reading->reference !== null || $reading->title !== null || $reading->text !== null,
        );
    }

    /**
     * @param  array<string, mixed>  $reading
     */
    private static function reading(array $reading): AelfReadingDTO
    {
        $intro = AelfText::line($reading['intro_lue'] ?? null);
        $content = AelfText::clean($reading['contenu'] ?? null);

        return new AelfReadingDTO(
            reference: AelfText::line($reading['ref'] ?? null),
            title: AelfText::line($reading['titre'] ?? null),
            text: $intro === null ? $content : ($content === null ? $intro : $intro."\n\n".$content),
        );
    }

    /**
     * @param  array<string, mixed>  $informations
     */
    private static function name(array $informations): ?string
    {
        $name = AelfText::line($informations['jour_liturgique_nom'] ?? null);

        if ($name === null || Str::lower($name) === 'de la férie') {
            $day = AelfText::line($informations['jour'] ?? null);
            $week = AelfText::line($informations['semaine'] ?? null);

            if ($day === null || $week === null) {
                return null;
            }

            $name = Str::ucfirst($day).' de la '.$week;
        }

        // « (semaine II du Psautier) », « [Psautier semaine propre] »
        $name = preg_replace('/\s*[(\[][^)\]]*psautier[^)\]]*[)\]]/iu', '', $name);
        // « 2ème » et « 1ère » deviennent « 2e » et « 1re » ; « Dimanche » et « Semaine » après un ordinal, en minuscules
        $name = preg_replace('/(?<=\d)(?:ème|eme)(?!\p{L})/u', 'e', $name);
        $name = preg_replace('/(?<!\d)1(?:ère|ere)(?!\p{L})/u', '1re', $name);
        $name = preg_replace_callback(
            '/(\d+(?:er|re|e)) (Dimanche|Semaine)(?!\p{L})/u',
            fn (array $match) => $match[1].' '.Str::lower($match[2]),
            $name,
        );
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return $name === '' ? null : $name;
    }
}
