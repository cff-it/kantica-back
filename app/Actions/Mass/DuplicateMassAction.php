<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\CreatedMassDTO;
use App\DTOs\Mass\MassDTO;
use App\Models\User;
use App\Repositories\MassRepository;
use App\Services\MassReadingsService;
use Illuminate\Support\Facades\DB;

/**
 * Duplication d'une messe (KAN-24, US-21) : une nouvelle messe, avec la date, le nom liturgique et le cycle saisis, reçoit
 * une copie de chaque partie de la source (même type, dans le même ordre), de son cantique et de son ordre de chant, cases
 * comprises, avec de nouveaux identifiants. La source n'est jamais modifiée et la copie en est indépendante. La copie
 * appartient à qui duplique (MassPolicy::delete) ; notes et visibilité gardent les valeurs par défaut de la base.
 *
 * Heure et « Messe dominicale » (KAN-106) : celles envoyées, sinon celles de la source (« la duplication recopie l'heure et
 * la case »). Les éléments sont ceux de la source, quelle que soit la case : la copie d'une messe dominicale pour un jour de
 * semaine garde son Gloria, que l'on retire à la main.
 *
 * Lectures du jour (KAN-109) : la copie ne reprend pas celles de la source (une autre date) ; les siennes sont récupérées de
 * l'AELF une fois la copie enregistrée, hors de la transaction, comme à la création.
 *
 * Dans une transaction, la messe source puis ses parties sont verrouillées avant la lecture : une composition de la source
 * (qui verrouille la partie) ou sa suppression passent avant ou après la copie, jamais pendant.
 */
readonly class DuplicateMassAction
{
    public function __construct(private MassRepository $masses, private MassReadingsService $readings) {}

    public function __invoke(int $sourceId, MassDTO $dto, User $creator): CreatedMassDTO
    {
        $copy = DB::transaction(function () use ($sourceId, $dto, $creator) {
            $source = $this->masses->findByIdForUpdate($sourceId);
            $parts = $this->masses->findPartsForCopy($sourceId);

            $mass = $this->masses->create([
                'date'            => $dto->date,
                'time'            => $dto->setsTime ? $dto->time : $source->time,
                'is_sunday_mass'  => $dto->isSundayMass ?? $source->is_sunday_mass,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                'created_by'      => $creator->id,
            ]);

            foreach ($parts as $part) {
                $this->masses->copyPart($part, $mass);
            }

            return $mass;
        });
        $readings = $this->readings->tryFill($copy->id);

        // Relue pour la réponse, comme une création : valeurs par défaut de la base, éléments dans l'ordre, lectures copiées
        return new CreatedMassDTO($this->masses->findWithParts($copy->id), $readings);
    }
}
