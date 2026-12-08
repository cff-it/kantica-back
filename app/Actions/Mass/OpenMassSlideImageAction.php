<?php

namespace App\Actions\Mass;

use App\Models\MassSlideImage;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideImageRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Fichier d'une image des diapositives (KAN-127), lu par l'éditeur, les miniatures et la projection avec le jeton de la
// personne. Une image d'une autre messe, inconnue ou retirée, ou un fichier disparu du disque : 404
readonly class OpenMassSlideImageAction
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideImageRepository $images,
    ) {}

    public function __invoke(int $massId, string $imageUuid): StreamedResponse
    {
        $this->masses->findById($massId);
        $image = $this->images->findOfMass($massId, $imageUuid);

        if (!$this->images->exists($image)) {
            throw (new ModelNotFoundException())->setModel(MassSlideImage::class, [$imageUuid,]);
        }

        return $this->images->response($image);
    }
}
