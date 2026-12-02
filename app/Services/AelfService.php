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
 * ses messes. Appelé côté serveur, avec un délai maximal (`kantica.aelf.timeout`) ; une réponse lisible est gardée en cache
 * par date et calendrier (`kantica.aelf.cache_hours`), une erreur jamais. Toute erreur (délai, réseau, statut, réponse
 * illisible), comme les appels coupés (`kantica.aelf.enabled`), lève AelfUnavailableException.
 */
class AelfService
{
    // Le jour liturgique d'une date, dans un calendrier (`afrique`, `france`, `romain`…)
    public function day(CarbonInterface $date, string $zone): AelfDayDTO
    {
        return AelfDay::fromPayload($this->masses($date->toDateString(), $zone));
    }

    /**
     * @return array<string, mixed>
     */
    private function masses(string $date, string $zone): array
    {
        if (!config('kantica.aelf.enabled')) {
            throw new AelfUnavailableException('Les appels à l\'AELF sont coupés (kantica.aelf.enabled).');
        }

        $key = "aelf:messes:{$zone}:{$date}";
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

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

        Cache::put($key, $payload, now()->addHours(config('kantica.aelf.cache_hours')));

        return $payload;
    }
}
