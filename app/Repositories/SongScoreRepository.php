<?php

namespace App\Repositories;

use App\Models\Song;
use App\Models\SongScore;
use Illuminate\Support\Facades\Storage;

class SongScoreRepository
{
    public function disk(): string
    {
        return (string) config('kantica.scores.disk');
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
     * @param  list<string>  $paths
     */
    public function deleteFiles(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk($this->disk())->delete($paths);
        }
    }
}
