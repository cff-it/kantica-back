<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramSlideDTO;
use App\DTOs\Mass\MassSlideStateDTO;
use App\DTOs\Mass\MassSlideSyncDTO;
use App\Enums\MassSlideOrigin;
use App\Enums\MassSlideStatus;
use App\Models\MassSlide;

/**
 * Mise à jour des diapositives enregistrées d'une messe d'après son programme (KAN-124, décisions du cadrage du lot 9), sans
 * rien écrire : le dépôt enregistre le résultat (écran des diapositives), le PPTX peut s'en servir tel quel. Sans diapositive
 * enregistrée, c'est la génération : une diapositive par diapositive du programme.
 *
 * Une diapositive générée retrouve sa source par l'élément de la messe et la place du texte dans l'élément (`sourceKey` de
 * MassProgramBuilder) :
 * - **non retouchée**, elle suit la messe seule : son contenu est refait d'après le programme, elle disparaît avec sa source ;
 * - **retouchée**, elle n'est jamais changée sans la personne : « À mettre à jour » quand le texte de sa source a changé
 *   (empreinte différente), « Retirée de la messe » quand sa source a disparu ;
 * - **supprimée** (gardée en corbeille), elle ne revient pas seule tant que sa source existe.
 * Une source nouvelle reçoit sa diapositive. Une diapositive **ajoutée** à la main n'est jamais touchée.
 *
 * Ordre : celui du programme pour les diapositives générées ; une diapositive ajoutée, déplacée à la main ou retirée de la
 * messe reste derrière la diapositive qui la précède aujourd'hui parmi celles qui suivent le programme (au début, sans elle).
 * Les rangs sont renumérotés de 1 à n.
 *
 * `$purgeTrash` (ouverture de l'écran) retire aussi pour de bon les diapositives en corbeille qui ne bloquent plus rien
 * (ajoutées, ou générées dont la source a disparu) : d'ici là, « Annuler » peut encore les remettre.
 */
final class MassSlideSync
{
    /**
     * @param  list<MassProgramSlideDTO>  $program  les diapositives du programme, dans l'ordre de projection
     * @param  iterable<MassSlide>  $slides  les diapositives enregistrées de la messe, en corbeille comprises, dans leur ordre
     */
    public static function apply(int $massId, array $program, iterable $slides, bool $purgeTrash = false): MassSlideSyncDTO
    {
        $sources = [];

        foreach ($program as $programSlide) {
            $sources[self::identity($programSlide->partId, $programSlide->sourceKey)] = $programSlide;
        }

        // Diapositives encore là, dans leur ordre actuel ; diapositives générées dont la source existe, corbeille comprise
        $deck = [];
        $known = [];
        $purged = [];

        foreach ($slides as $slide) {
            $identity = self::identityOf($slide);
            $hasSource = $identity !== null && isset($sources[$identity]);

            if ($hasSource) {
                $known[$identity] = $slide;
            }

            if ($slide->trashed()) {
                if (!$hasSource && $purgeTrash) {
                    $purged[] = $slide;
                }

                continue;
            }

            // Non retouchée, elle disparaît avec sa source
            if (!$hasSource && $slide->origin === MassSlideOrigin::Generated && !$slide->retouched) {
                $purged[] = $slide;

                continue;
            }

            $deck[] = $slide;
        }

        $statuses = [];
        $sourceOf = [];
        // Diapositives qui suivent l'ordre du programme, dans cet ordre
        $followers = [];

        foreach ($program as $programSlide) {
            $slide = $known[self::identity($programSlide->partId, $programSlide->sourceKey)] ?? null;

            if ($slide === null) {
                $slide = new MassSlide([
                    'mass_id'      => $massId,
                    'origin'       => MassSlideOrigin::Generated,
                    'mass_part_id' => $programSlide->partId,
                    'source_key'   => $programSlide->sourceKey,
                ]);
                self::follow($slide, $programSlide);
            } elseif ($slide->trashed()) {
                continue;
            } elseif (!$slide->retouched) {
                self::follow($slide, $programSlide);
            } elseif ($slide->source_hash !== SlideTemplate::fingerprint($programSlide)) {
                $statuses[spl_object_id($slide)] = MassSlideStatus::Outdated;
            }

            $sourceOf[spl_object_id($slide)] = $programSlide;

            if (!$slide->moved) {
                $followers[] = $slide;
            }
        }

        // Les autres restent derrière la diapositive qui les précède parmi celles qui suivent le programme
        $isFollower = array_fill_keys(array_map(spl_object_id(...), $followers), true);
        $anchor = 'start';
        $groups = [];

        foreach ($deck as $slide) {
            if (isset($isFollower[spl_object_id($slide)])) {
                $anchor = spl_object_id($slide);

                continue;
            }

            if ($slide->origin === MassSlideOrigin::Generated && !isset($sourceOf[spl_object_id($slide)])) {
                $statuses[spl_object_id($slide)] = MassSlideStatus::Removed;
            }

            $groups[$anchor][] = $slide;
        }

        $ordered = $groups['start'] ?? [];

        foreach ($followers as $follower) {
            $ordered[] = $follower;
            array_push($ordered, ...($groups[spl_object_id($follower)] ?? []));
        }

        $states = [];

        foreach ($ordered as $index => $slide) {
            $slide->position = $index + 1;
            $states[] = new MassSlideStateDTO(
                $slide,
                $statuses[spl_object_id($slide)] ?? null,
                $sourceOf[spl_object_id($slide)] ?? null,
            );
        }

        return new MassSlideSyncDTO($states, $purged, $program);
    }

    /**
     * Une diapositive générée posée à la main (KAN-126 : déplacée ou remise de la corbeille) suit-elle encore l'ordre du
     * programme ? Oui quand sa source vient après celle de la diapositive qui la précède parmi celles qui suivent le
     * programme, et avant celle de la diapositive qui la suit : sa place dans le programme est alors celle où on l'a mise.
     * Sinon, elle sera « déplacée » (`moved`) et restera où on l'a mise, derrière la diapositive qui la précède. Une diapositive
     * sans source dans le programme (ajoutée, ou retirée de la messe) ne le suit pas. Avec cette règle, `apply` rend
     * exactement l'ordre demandé
     *
     * @param  list<MassProgramSlideDTO>  $program
     * @param  list<MassSlide>  $slides  les diapositives de la messe dans leur nouvel ordre, corbeille comprise
     */
    public static function keepsProgramOrder(array $program, array $slides, MassSlide $slide): bool
    {
        $ranks = self::ranks($program);
        $rank = self::rankOf($ranks, $slide);

        if ($rank === null) {
            return false;
        }

        $previous = -1;
        $passed = false;

        foreach ($slides as $other) {
            if ($other === $slide) {
                $passed = true;

                continue;
            }

            $otherRank = self::rankOf($ranks, $other);

            // Seules comptent celles qui suivent le programme : générées avec une source, ni déplacées ni en corbeille
            if ($otherRank === null || $other->moved || $other->trashed()) {
                continue;
            }

            if (!$passed) {
                $previous = $otherRank;
            } else {
                return $previous < $rank && $rank < $otherRank;
            }
        }

        return $previous < $rank;
    }

    /**
     * Une diapositive sortie de la corbeille (KAN-126) resterait-elle à la mise à jour ? Toutes, sauf une diapositive générée
     * non retouchée dont la source a quitté le programme : `apply` la retirerait aussitôt (« Non retouchée, elle disparaît avec
     * sa source »)
     *
     * @param  list<MassProgramSlideDTO>  $program
     */
    public static function keeps(array $program, MassSlide $slide): bool
    {
        return $slide->origin !== MassSlideOrigin::Generated || $slide->retouched
            || self::rankOf(self::ranks($program), $slide) !== null;
    }

    /**
     * Rang de chaque source dans le programme
     *
     * @param  list<MassProgramSlideDTO>  $program
     * @return array<string, int>
     */
    private static function ranks(array $program): array
    {
        $ranks = [];

        foreach ($program as $rank => $programSlide) {
            $ranks[self::identity($programSlide->partId, $programSlide->sourceKey)] = $rank;
        }

        return $ranks;
    }

    /**
     * @param  array<string, int>  $ranks
     */
    private static function rankOf(array $ranks, MassSlide $slide): ?int
    {
        $identity = self::identityOf($slide);

        return $identity === null ? null : $ranks[$identity] ?? null;
    }

    // Contenu et empreinte refaits d'après le programme : un contenu identique ne change rien à enregistrer
    private static function follow(MassSlide $slide, MassProgramSlideDTO $source): void
    {
        $slide->objects = SlideTemplate::objects($source);
        $slide->source_hash = SlideTemplate::fingerprint($source);
    }

    // Source d'une diapositive générée ; aucune pour une diapositive ajoutée, ou dont l'élément a été retiré de la messe
    private static function identityOf(MassSlide $slide): ?string
    {
        if ($slide->origin !== MassSlideOrigin::Generated || $slide->mass_part_id === null || $slide->source_key === null) {
            return null;
        }

        return self::identity($slide->mass_part_id, $slide->source_key);
    }

    private static function identity(int $partId, string $sourceKey): string
    {
        return $partId.'|'.$sourceKey;
    }
}
