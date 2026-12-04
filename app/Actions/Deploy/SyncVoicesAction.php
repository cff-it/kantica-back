<?php

namespace App\Actions\Deploy;

use App\Enums\VoicePart;
use App\Repositories\VoiceRepository;
use Illuminate\Support\Facades\DB;

// Étape « Pupitres et types de voix » de `app:deploy` (et de VoiceSeeder)
readonly class SyncVoicesAction
{
    public function __construct(
        private VoiceRepository $voices,
    ) {}

    // Idempotent : crée les pupitres manquants, renomme un pupitre si besoin ; retourne le nombre d'éléments créés ou mis à
    // jour. Un pupitre ne reçoit ses types de voix de départ qu'à sa création (KAN-116) : un type retiré ou renommé par l'admin
    // n'est jamais recréé au déploiement suivant. Les pupitres d'avant KAN-116 ont reçu les leurs de la migration
    // `2026_12_04_000004`.
    public function __invoke(): int
    {
        return DB::transaction(function (): int {
            $changed = 0;

            foreach (VoicePart::cases() as $part) {
                $group = $this->voices->updateOrCreateGroup($part->value, $part->name);
                $changed += (int) ($group->wasRecentlyCreated || $group->wasChanged());

                if (!$group->wasRecentlyCreated) {
                    continue;
                }

                foreach ($part->startingTypes() as $name) {
                    $this->voices->createType($group, $name);
                    $changed++;
                }
            }

            return $changed;
        });
    }
}
