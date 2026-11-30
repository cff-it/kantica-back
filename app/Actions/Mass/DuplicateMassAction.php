<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\Models\Mass;
use App\Models\User;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

/**
 * Duplication d'une messe (KAN-24, US-21) : une nouvelle messe, avec la date, le nom liturgique et le cycle saisis, reçoit
 * une copie de chaque partie de la source (même type, dans le même ordre), de son cantique et de son ordre de chant, cases
 * comprises, avec de nouveaux identifiants. La source n'est jamais modifiée et la copie en est indépendante. La copie
 * appartient à qui duplique (MassPolicy::delete) ; notes et visibilité gardent les valeurs par défaut de la base.
 *
 * Dans une transaction, la messe source puis ses parties sont verrouillées avant la lecture : une composition de la source
 * (qui verrouille la partie) ou sa suppression passent avant ou après la copie, jamais pendant.
 */
readonly class DuplicateMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $sourceId, MassDTO $dto, User $creator): Mass
    {
        return DB::transaction(function () use ($sourceId, $dto, $creator) {
            $this->masses->findByIdForUpdate($sourceId);
            $parts = $this->masses->findPartsForCopy($sourceId);

            $mass = $this->masses->create([
                'date'            => $dto->date,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                'created_by'      => $creator->id,
            ]);

            foreach ($parts as $part) {
                $this->masses->copyPart($part, $mass);
            }

            // Relue pour la réponse, comme une création : valeurs par défaut de la base et parties dans l'ordre
            return $this->masses->findWithParts($mass->id);
        });
    }
}
