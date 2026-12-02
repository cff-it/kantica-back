<?php

namespace App\Http\Controllers;

use App\Actions\Song\DeleteSongScoreAction;
use App\Actions\Song\OpenSongScoreAction;
use App\Actions\Song\StoreSongScoreAction;
use App\Actions\Song\UpdateSongScoreAction;
use App\Http\Requests\Song\DeleteSongScoreRequest;
use App\Http\Requests\Song\StoreSongScoreRequest;
use App\Http\Requests\Song\UpdateSongScoreRequest;
use App\Http\Resources\SongScoreResource;
use App\Repositories\SongScoreRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Partitions d'un chant (KAN-100) : dépôt, masquage et retrait par l'admin ; ouverture par adresse signée, sans jeton
class SongScoreController extends Controller
{
    public function store(StoreSongScoreRequest $request, int $song, StoreSongScoreAction $action): JsonResponse
    {
        $score = $action($song, $request->uploadedScore(), $request->user()?->id);

        return SongScoreResource::make($score)->response()->setStatusCode(201);
    }

    public function update(UpdateSongScoreRequest $request, int $song, int $score, UpdateSongScoreAction $action): SongScoreResource
    {
        return SongScoreResource::make($action($song, $score, $request->boolean('is_masked')));
    }

    public function destroy(DeleteSongScoreRequest $request, int $song, int $score, DeleteSongScoreAction $action): JsonResponse
    {
        $action($song, $score);

        return response()->json(null, 204);
    }

    // Le fichier s'affiche dans l'onglet (PDF ou image), sous son nom d'origine
    public function file(Request $request, int $score, OpenSongScoreAction $action, SongScoreRepository $scores): StreamedResponse
    {
        $found = $action($score, $request->query('admin') === '1');

        return Storage::disk($scores->disk())->response(
            $found->path,
            $found->original_name,
            ['Content-Type' => $found->mime, 'Cache-Control' => 'private, max-age=300',],
            'inline',
        );
    }
}
