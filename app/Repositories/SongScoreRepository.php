<?php

namespace App\Repositories;

use App\Models\Song;
use App\Models\SongScore;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SongScoreRepository
{
    public function disk(): string
    {
        return (string) config('kantica.scores.disk');
    }

    public function exists(SongScore $score): bool
    {
        return Storage::disk($this->disk())->exists($score->path);
    }

    // Le fichier, affiché dans l'onglet (PDF ou image) sous son nom d'origine. `no-store` : une partition masquée ou
    // retirée ne reste pas dans le cache du navigateur ; `nosniff` : servi depuis l'origine de l'API, il n'est lu que sous le
    // type relevé sur son contenu au dépôt (revues de la PR)
    public function response(SongScore $score): StreamedResponse
    {
        return Storage::disk($this->disk())->response(
            $score->path,
            $score->original_name,
            ['Content-Type' => $score->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',],
            'inline',
        );
    }

    public function create(array $data): SongScore
    {
        return SongScore::create($data);
    }

    public function findById(int $id): SongScore
    {
        return SongScore::findOrFail($id);
    }

    // Une partition de ce chant ; celle d'un autre chant donne un 404 comme une partition inconnue
    public function findForSong(Song $song, int $id): SongScore
    {
        return $song->scores()->whereKey($id)->firstOrFail();
    }

    /**
     * Chemins des fichiers des partitions d'un chant, masquées comprises
     *
     * @return list<string>
     */
    public function pathsForSong(Song $song): array
    {
        return $song->scores()->pluck('path')->all();
    }

    public function update(SongScore $score, array $data): SongScore
    {
        $score->update($data);

        return $score->fresh();
    }

    public function delete(SongScore $score): void
    {
        $score->delete();
    }

    /**
     * Un échec (disque S3 ou volume indisponible) ne bloque pas le retrait, déjà validé : il est journalisé, pour retrouver
     * les fichiers restés sur le disque (revue de la PR)
     *
     * @param  list<string>  $paths
     */
    public function deleteFiles(array $paths): void
    {
        if ($paths !== [] && !Storage::disk($this->disk())->delete($paths)) {
            Log::warning('Partitions : fichiers non supprimés du disque.', ['disk' => $this->disk(), 'paths' => $paths,]);
        }
    }
}
