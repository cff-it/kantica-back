<?php

namespace App\Observers;

use App\Models\Song;
use App\Support\SongSearchText;

// Texte de recherche tiré du chant lui-même (KAN-101) : titre, noms usuels, auteur et cote, recalculés à chaque
// enregistrement du modèle, d'où qu'il vienne (action, jeu de démonstration, script). Ses strophes et ce qu'il cite
// (catégories, livrets, messe chantée) sont recalculés par SongRepository::refreshSearch, appelé par les actions qui les
// modifient. Une colonne n'est recalculée que si ce dont elle dépend change (ou à la création) et a été lu : un chant chargé
// en partie (`select`) puis enregistré n'efface pas son texte (revue de la PR)
class SongSearchObserver
{
    private const array SOURCES = [
        'search_title'   => ['title',],
        'search_aliases' => ['aliases',],
        'search_details' => ['author', 'reference',],
    ];

    public function saving(Song $song): void
    {
        $text = SongSearchText::own($song);
        $attributes = $song->getAttributes();

        foreach (self::SOURCES as $column => $sources) {
            $loaded = collect($sources)->every(fn (string $source) => array_key_exists($source, $attributes));

            if (!$song->exists || ($song->isDirty($sources) && $loaded)) {
                $song->forceFill([$column => $text[$column],]);
            }
        }
    }
}
