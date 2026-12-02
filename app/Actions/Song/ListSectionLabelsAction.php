<?php

namespace App\Actions\Song;

use App\Repositories\SongSectionRepository;

// Libellés des strophes « autre » déjà utilisés (KAN-97) : suggestions du champ « Libellé » du formulaire d'un chant
readonly class ListSectionLabelsAction
{
    public function __construct(private SongSectionRepository $sections) {}

    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return $this->sections->otherLabels();
    }
}
