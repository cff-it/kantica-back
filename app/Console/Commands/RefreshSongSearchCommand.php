<?php

namespace App\Console\Commands;

use App\Actions\Song\RefreshSongSearchAction;
use Illuminate\Console\Command;

// Texte de recherche de tous les chants recalculé (KAN-101) : à lancer après une écriture faite hors de l'application
// (script, console) sur les strophes d'un chant ou ce qu'il cite. L'application le tient à jour à chaque enregistrement
class RefreshSongSearchCommand extends Command
{
    protected $signature = 'app:refresh-song-search';

    protected $description = 'Recalcule le texte de recherche de tous les chants (KAN-101)';

    public function handle(RefreshSongSearchAction $refresh): int
    {
        $this->info('Texte de recherche recalculé pour '.$refresh(all: true).' chant(s).');

        return self::SUCCESS;
    }
}
