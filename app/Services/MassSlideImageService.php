<?php

namespace App\Services;

use App\Models\MassSlide;
use App\Models\MassSlideImage;
use App\Repositories\MassSlideImageRepository;
use App\Repositories\MassSlideRepository;
use App\Support\JpegOrientation;
use App\Support\SlideImageFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Images des diapositives d'une messe (KAN-127) et objets qui les citent. À appeler messe verrouillée, dans la transaction
 * d'une action des diapositives (MassSlideService::synchronize verrouille la messe) : un envoi, un enregistrement et le
 * nettoyage d'une même messe passent l'un après l'autre.
 */
class MassSlideImageService
{
    // Images d'une messe au plus, citées ou non (décision du lot : une limite large plutôt qu'aucune)
    public const int MAX_IMAGES = 100;

    // Une image n'est retirée qu'envoyée depuis ce délai : celle qu'on vient d'envoyer n'est pas encore posée sur sa diapositive
    // (l'éditeur l'enregistre juste après), et cet enregistrement peut attendre le retour du réseau. Large (revue de la PR) :
    // un autre membre qui ouvre l'écran entre-temps ne doit pas la retirer ; le fichier en trop ne reste qu'un jour
    public const int UNUSED_GRACE_HOURS = 24;

    // Poids des images d'un PPTX au plus (chacune comptée une fois, même posée sur plusieurs diapositives : SlideDeckZipAdapter ne
    // l'écrit qu'une fois) : le fichier se construit en mémoire, et un PPTX plus lourd se télécharge et s'ouvre mal. Mesuré à 99 %
    // de ce plafond (dix images incompressibles, dont cinq JPEG tournés) : 139 Mo au plus, pour les 256 Mo de PHP (revue de la PR)
    public const int MAX_DECK_IMAGE_BYTES = 100 * 1024 * 1024;

    public function __construct(
        private MassSlideImageRepository $images,
        private MassSlideRepository $slides,
    ) {}

    /**
     * UUID des images cités par ces objets, sans doublon, dans leur ordre
     *
     * @param  list<array<string, mixed>>  $objects
     * @return list<string>
     */
    public static function citedBy(array $objects): array
    {
        $uuids = [];

        foreach ($objects as $object) {
            if (($object['type'] ?? null) === 'image' && is_string($object['image'] ?? null)) {
                $uuids[$object['image']] = true;
            }
        }

        return array_keys($uuids);
    }

    /**
     * Chaque objet image cite une image de cette messe ; sinon 422 sur son image (image retirée entre-temps, d'une autre messe
     * ou inconnue). Objets à la forme enregistrée (SlideTemplate::normalize : UUID en minuscules)
     *
     * @param  list<array<string, mixed>>  $objects
     */
    public function ensureAvailable(int $massId, array $objects): void
    {
        $available = $this->images->ofMass($massId, self::citedBy($objects));
        $errors = [];

        foreach ($objects as $index => $object) {
            if (($object['type'] ?? null) === 'image' && !$available->has($object['image'])) {
                $errors["objects.{$index}.image"] = 'Cette image n\'est plus disponible : retirez-la de la diapositive.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    // Une image de plus est permise ; sinon 422 sur le fichier. Toutes les images comptent, posées ou non (la limite borne ce
    // qu'une messe garde sur le disque) ; le message dit quand une image inutilisée libère sa place (purgeUnused, revue de la
    // PR). L'envoi ne la retire pas lui-même : « Annuler », dans un éditeur ouvert, peut encore remettre l'image sur sa
    // diapositive
    public function ensureRoom(int $massId): void
    {
        if ($this->images->countOfMass($massId) >= self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'file' => 'Une messe ne peut pas avoir plus de '.self::MAX_IMAGES.' images. Les images qu\'aucune diapositive '
                    .'n\'utilise sont retirées un jour après leur envoi, à la prochaine ouverture des diapositives.',
            ]);
        }
    }

    /**
     * Retire les images qu'aucune diapositive de la messe ne cite plus, corbeille comprise (« Annuler » peut remettre une
     * diapositive supprimée), envoyées depuis plus de 24 heures : leurs lignes, puis leurs fichiers une fois la transaction
     * validée (annulée, les images restent avec leurs fichiers)
     */
    public function purgeUnused(int $massId): void
    {
        $used = [];

        foreach ($this->slides->allOfMass($massId) as $slide) {
            /** @var MassSlide $slide */
            array_push($used, ...self::citedBy($slide->objects ?? []));
        }

        $unused = $this->images->unusedOfMass(
            $massId,
            array_values(array_unique($used)),
            now()->subHours(self::UNUSED_GRACE_HOURS),
        );

        if ($unused->isEmpty()) {
            return;
        }

        $paths = $unused->pluck('path')->all();
        $this->images->deleteRows($unused->modelKeys());

        DB::afterCommit(fn () => $this->images->deleteFiles($paths));
    }

    /**
     * Images citées par ces diapositives (celles du PPTX), par UUID
     *
     * @param  list<MassSlide>  $slides
     * @return Collection<string, MassSlideImage>
     */
    public function ofDeck(int $massId, array $slides): Collection
    {
        $uuids = [];

        foreach ($slides as $slide) {
            array_push($uuids, ...self::citedBy($slide->objects ?? []));
        }

        return $this->images->ofMass($massId, array_values(array_unique($uuids)));
    }

    /**
     * Octets de ces images, prêts pour le PPTX (orientation d'un JPEG remise à 1 : voir SlideImageFile). 422 sur la messe si
     * leur poids dépasse MAX_DECK_IMAGE_BYTES, avant toute lecture. Une image dont le fichier a disparu du disque est omise, et
     * journalisée
     *
     * @param  Collection<string, MassSlideImage>  $images
     * @return array<string, SlideImageFile>
     */
    public function files(Collection $images): array
    {
        if ($images->sum('size') > self::MAX_DECK_IMAGE_BYTES) {
            throw ValidationException::withMessages([
                'mass' => 'Le PPTX dépasserait '.(self::MAX_DECK_IMAGE_BYTES / 1024 / 1024).' Mo d\'images : retirez des images des '
                    .'diapositives ou remplacez-les par des images plus légères.',
            ]);
        }

        $files = [];

        foreach ($images as $image) {
            $contents = $this->images->contents($image);

            if ($contents === null) {
                Log::warning('Images des diapositives : fichier absent du disque, image omise du PPTX.', [
                    'image' => $image->uuid,
                    'path'  => $image->path,
                ]);

                continue;
            }

            $files[$image->uuid] = new SlideImageFile(
                uuid: $image->uuid,
                mime: $image->mime,
                width: $image->width,
                height: $image->height,
                orientation: $image->orientation,
                contents: $image->mime === 'image/jpeg' ? JpegOrientation::reset($contents) : $contents,
            );
        }

        return $files;
    }
}
