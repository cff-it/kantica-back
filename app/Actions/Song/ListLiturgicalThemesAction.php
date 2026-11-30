<?php

namespace App\Actions\Song;

use App\Repositories\SongThemeRepository;
use Illuminate\Database\Eloquent\Collection;

// Thèmes liturgiques (KAN-23) : écran « Thèmes », choix des thèmes d'un cantique et filtres du répertoire
readonly class ListLiturgicalThemesAction
{
    public function __construct(private SongThemeRepository $themes) {}

    // Dans l'ordre de leur création : les thèmes de départ dans l'ordre de l'année liturgique, puis ceux de l'admin
    public function __invoke(): Collection
    {
        return $this->themes->all();
    }
}
