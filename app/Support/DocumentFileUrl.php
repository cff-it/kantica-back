<?php

namespace App\Support;

use App\Models\Document;
use Illuminate\Support\Facades\URL;

// Adresse d'ouverture d'un PDF importé, comme celle d'une partition (SongScoreUrl) : signée, relative et de courte durée, un
// nouvel onglet n'envoyant pas le jeton Bearer. Un brouillon ne s'ouvre que par une adresse émise pour qui gère la documentation
// (`draft=1`, couvert par la signature), qui vaut moins longtemps
final class DocumentFileUrl
{
    public static function for(Document $document): string
    {
        $draft = $document->published_at === null;
        $minutes = (int) config($draft ? 'kantica.documents.draft_url_minutes' : 'kantica.documents.url_minutes');

        return URL::temporarySignedRoute(
            'documents.file',
            now()->addMinutes($minutes),
            ['document' => $document->uuid, ...($draft ? ['draft' => 1,] : []),],
            absolute: false,
        );
    }
}
