<?php

namespace App\Actions\Song;

use App\Models\SongScore;
use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

// Dépôt d'une partition (KAN-100, admin) : le fichier est rangé sur le disque des partitions, sous l'UUID du chant et un nom
// aléatoire dont l'extension vient du contenu (SongScoreRepository::storeFile), puis la ligne est créée, avec le nom
// d'origine nettoyé par la requête. Le fichier est rangé avant la transaction : son écriture (10 Mo, vers S3 plus tard) ne
// tient pas le verrou du chant (revue de la PR). La ligne est créée chant verrouillé : une suppression simultanée passe
// avant (404) ou après (qui retire aussi ce fichier). Si la ligne n'est pas écrite (chant supprimé entre-temps, erreur), le
// fichier rangé est retiré : pas de fichier orphelin
readonly class StoreSongScoreAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId, UploadedFile $file, string $name, ?int $uploadedBy): SongScore
    {
        $path = $this->scores->storeFile($file, $this->songs->findById($songId));

        try {
            return DB::transaction(function () use ($songId, $file, $name, $uploadedBy, $path): SongScore {
                $song = $this->songs->findByIdForUpdate($songId);

                return $this->scores->create([
                    'song_id'       => $song->id,
                    'original_name' => $name,
                    'path'          => $path,
                    'mime'          => (string) $file->getMimeType(),
                    'size'          => (int) $file->getSize(),
                    'is_masked'     => false,
                    'uploaded_by'   => $uploadedBy,
                ]);
            });
        } catch (Throwable $exception) {
            $this->scores->deleteFiles([$path,]);

            throw $exception;
        }
    }
}
