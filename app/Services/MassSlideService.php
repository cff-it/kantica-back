<?php

namespace App\Services;

use App\DTOs\Mass\MassSlideStateDTO;
use App\DTOs\Mass\MassSlideSyncDTO;
use App\Enums\MassSlideOrigin;
use App\Models\MassSlide;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideRepository;
use App\Support\MassProgramBuilder;
use App\Support\MassSlideSync;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Diapositives enregistrées d'une messe, mises à jour d'après son programme puis enregistrées (KAN-124, MassSlideSync) ; sans
 * diapositive enregistrée, elles sont générées. À appeler dans une transaction : la messe est verrouillée d'abord (404 si elle
 * n'existe pas), puis son programme est relu, pour que deux mises à jour passent l'une après l'autre.
 */
class MassSlideService
{
    // Diapositives d'une messe au plus pour en ajouter une ou en remettre une de la corbeille (KAN-126) ; celles que la messe
    // produit ne sont pas bornées
    public const int MAX_SLIDES = 300;

    public function __construct(
        private MassRepository $masses,
        private MassSlideRepository $slides,
    ) {}

    public function synchronize(int $massId, bool $purgeTrash = false): MassSlideSyncDTO
    {
        $this->masses->findByIdForUpdate($massId);
        $program = MassProgramBuilder::build($this->masses->findForProgram($massId));
        $sync = MassSlideSync::apply($massId, $program->slides, $this->slides->allOfMass($massId), $purgeTrash);
        $this->slides->save($sync);

        return $sync;
    }

    /**
     * Pose une diapositive juste derrière `$after` (au début sans elle) : ajoutée, déplacée ou remise de la corbeille
     * (KAN-126), puis met les diapositives à jour d'après le même programme et les enregistre. Une diapositive générée posée à
     * la main est « déplacée » quand sa place ne suit plus l'ordre du programme (MassSlideSync::keepsProgramOrder) : elle reste
     * alors où on l'a mise. À appeler après `synchronize`, dans la même transaction (la messe est déjà verrouillée)
     */
    public function place(MassSlideSyncDTO $sync, MassSlide $slide, ?MassSlide $after): MassSlideSyncDTO
    {
        // Toutes, corbeille comprise : une diapositive générée supprimée ne doit pas revenir
        $slides = array_values(array_filter(
            $this->slides->allOfMass($slide->mass_id)->all(),
            fn (MassSlide $other) => !$slide->exists || $other->id !== $slide->id,
        ));
        $index = 0;

        foreach ($slides as $position => $other) {
            if ($after !== null && $other->id === $after->id) {
                $index = $position + 1;

                break;
            }
        }

        array_splice($slides, $index, 0, [$slide,]);

        if ($slide->origin === MassSlideOrigin::Generated) {
            $slide->moved = !MassSlideSync::keepsProgramOrder($sync->program, $slides, $slide);
        }

        $placed = MassSlideSync::apply($slide->mass_id, $sync->program, $slides);
        $this->slides->save($placed);

        return $placed;
    }

    // Une diapositive de la messe, hors corbeille (UUID comparé en minuscules) ; 404 sinon
    public function find(MassSlideSyncDTO $sync, string $uuid): MassSlideStateDTO
    {
        $uuid = strtolower($uuid);

        foreach ($sync->states as $state) {
            if ($state->slide->uuid === $uuid) {
                return $state;
            }
        }

        throw (new ModelNotFoundException())->setModel(MassSlide::class, [$uuid,]);
    }

    // Une diapositive de la messe, corbeille comprise (KAN-126 : « Annuler » une suppression ; UUID comparé en minuscules) ;
    // 404 sinon, et pour une diapositive retirée pour de bon
    public function findWithTrashed(int $massId, string $uuid): MassSlide
    {
        return $this->slides->findOfMass($massId, strtolower($uuid));
    }

    /**
     * La diapositive derrière laquelle en poser une autre (KAN-126) : une diapositive de la messe hors corbeille, jamais
     * `$slide` elle-même ; `null` pour le début. 422 sur `after` sinon : la liste affichée n'est plus celle du back
     */
    public function findAfter(MassSlideSyncDTO $sync, ?string $after, ?MassSlide $slide = null): ?MassSlide
    {
        if ($after === null) {
            return null;
        }

        $after = strtolower($after);

        if ($slide !== null && $slide->uuid === $after) {
            throw ValidationException::withMessages(['after' => 'Une diapositive ne peut pas être placée derrière elle-même.',]);
        }

        foreach ($sync->states as $state) {
            if ($state->slide->uuid === $after) {
                return $state->slide;
            }
        }

        throw ValidationException::withMessages(['after' => 'Les diapositives ont changé entre-temps : rechargez la page.',]);
    }

    // Place pour une diapositive de plus (KAN-126) : 422 au-delà de MAX_SLIDES
    public function ensureRoom(MassSlideSyncDTO $sync): void
    {
        if (count($sync->states) >= self::MAX_SLIDES) {
            throw ValidationException::withMessages([
                'slide' => 'Une messe ne peut pas avoir plus de '.self::MAX_SLIDES.' diapositives.',
            ]);
        }
    }
}
