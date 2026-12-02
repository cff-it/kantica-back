<?php

namespace App\Services;

use App\DTOs\Aelf\AelfDayDTO;
use App\Exceptions\AelfUnavailableException;
use App\Support\AelfDay;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client de l'AELF (KAN-109) : `/v1/messes/{date}/{calendrier}`, sans clé, qui donne le jour liturgique et les lectures de
 * ses messes. Appelé côté serveur, avec un délai maximal (`kantica.aelf.timeout`) ; le jour lu (nom et lectures nettoyées,
 * pas la réponse brute en HTML) est gardé en cache par date et calendrier (`kantica.aelf.cache_hours`), une erreur ou un
 * jour sans lecture jamais.
 * Toute erreur (délai, réseau, statut, réponse illisible), comme les appels coupés (`kantica.aelf.enabled`) ou suspendus
 * (coupe-circuit d'une minute après un échec), lève AelfUnavailableException. Les routes qui l'appellent sont limitées en nombre d'appels (revue de la PR).
 */
class AelfService
{
    // Coupe-circuit : après un échec, l'AELF n'est plus appelée pendant une minute (les jours en cache restent servis). Chaque
    // appel retiendrait sinon un worker PHP-FPM jusqu'au délai maximal, et une panne de l'AELF saturerait l'API, dont le pool
    // est commun (revue de la PR)
    private const string PAUSE_KEY = 'aelf:pause';

    private const int PAUSE_SECONDS = 60;

    // Le jour liturgique d'une date, dans un calendrier (`afrique`, `france`, `romain`…)
    public function day(CarbonInterface $date, string $zone): AelfDayDTO
    {
        if (!config('kantica.aelf.enabled')) {
            throw new AelfUnavailableException('Les appels à l\'AELF sont coupés (kantica.aelf.enabled).');
        }

        $key = "aelf:jour:{$zone}:{$date->toDateString()}";
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return AelfDayDTO::fromArray($cached);
        }

        if (Cache::has(self::PAUSE_KEY)) {
            throw new AelfUnavailableException('L\'AELF a échoué il y a moins d\'une minute : appel suspendu.');
        }

        try {
            $payload = $this->masses($date->toDateString(), $zone);
        } catch (AelfUnavailableException $exception) {
            Cache::put(self::PAUSE_KEY, true, now()->addSeconds(self::PAUSE_SECONDS));

            throw $exception;
        }

        $day = AelfDay::fromPayload($payload);

        // Un jour sans lecture n'est pas gardé : l'AELF peut publier ses lectures plus tard, et « Récupérer les lectures du
        // jour » répondrait sinon « pas de lectures » pendant 24 h (revue de la PR)
        if ($day->readings !== []) {
            Cache::put($key, $day->toArray(), now()->addHours(config('kantica.aelf.cache_hours')));
        }

        return $day;
    }

    /**
     * @return array<string, mixed>
     */
    private function masses(string $date, string $zone): array
    {
        try {
            $response = Http::baseUrl(config('kantica.aelf.url'))
                ->timeout(config('kantica.aelf.timeout'))
                ->connectTimeout(min(3, config('kantica.aelf.timeout')))
                ->acceptJson()
                ->withUserAgent('Kantica')
                ->get("messes/{$date}/{$zone}");
        } catch (ConnectionException $exception) {
            throw new AelfUnavailableException('L\'AELF ne répond pas : '.$exception->getMessage(), previous: $exception);
        }

        $payload = $response->successful() ? $response->json() : null;

        if (!is_array($payload) || !is_array($payload['messes'] ?? null)) {
            throw new AelfUnavailableException('Réponse de l\'AELF illisible (statut '.$response->status().').');
        }

        return $payload;
    }
}
