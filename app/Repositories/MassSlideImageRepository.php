<?php

namespace App\Repositories;

use App\Models\Mass;
use App\Models\MassSlideImage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Images des diapositives d'une messe (KAN-127) : leurs lignes et leurs fichiers, sur le disque `kantica.slide_images.disk`.
// Seul ce dépôt écrit sur ce disque
class MassSlideImageRepository
{
    public function disk(): string
    {
        return (string) config('kantica.slide_images.disk');
    }

    // Rangé sous l'UUID de la messe et un nom aléatoire dont l'extension vient du contenu ; renvoie son chemin
    public function storeFile(UploadedFile $file, Mass $mass): string
    {
        return (string) $file->store('slide-images/'.$mass->uuid, $this->disk());
    }

    public function create(array $data): MassSlideImage
    {
        return MassSlideImage::create($data);
    }

    public function countOfMass(int $massId): int
    {
        return MassSlideImage::query()->where('mass_id', $massId)->count();
    }

    // Une image de cette messe ; celle d'une autre messe donne un 404, comme une image inconnue
    public function findOfMass(int $massId, string $uuid): MassSlideImage
    {
        return MassSlideImage::query()->where('mass_id', $massId)->where('uuid', strtolower($uuid))->firstOrFail();
    }

    /**
     * Les images de la messe parmi ces UUID, par UUID
     *
     * @param  list<string>  $uuids
     * @return Collection<string, MassSlideImage>
     */
    public function ofMass(int $massId, array $uuids): Collection
    {
        if ($uuids === []) {
            return new Collection();
        }

        return MassSlideImage::query()->where('mass_id', $massId)->whereIn('uuid', $uuids)->get()->keyBy('uuid');
    }

    /**
     * Les images de la messe qu'aucun de ces UUID ne cite, envoyées avant `$before`
     *
     * @param  list<string>  $used
     * @return Collection<int, MassSlideImage>
     */
    public function unusedOfMass(int $massId, array $used, CarbonInterface $before): Collection
    {
        return MassSlideImage::query()
            ->where('mass_id', $massId)
            ->whereNotIn('uuid', $used)
            ->where('created_at', '<', $before)
            ->get();
    }

    /**
     * @param  list<int>  $ids
     */
    public function deleteRows(array $ids): void
    {
        if ($ids !== []) {
            MassSlideImage::query()->whereKey($ids)->delete();
        }
    }

    /**
     * Chemins des fichiers des images de la messe
     *
     * @return list<string>
     */
    public function pathsOfMass(int $massId): array
    {
        return MassSlideImage::query()->where('mass_id', $massId)->pluck('path')->all();
    }

    public function exists(MassSlideImage $image): bool
    {
        return Storage::disk($this->disk())->exists($image->path);
    }

    // Le fichier, sous le type relevé à l'envoi (`nosniff`). Son contenu ne change jamais pour un UUID donné : le navigateur le
    // garde un an sans redemander (`immutable`), pour cette seule personne (`private`)
    public function response(MassSlideImage $image): StreamedResponse
    {
        return Storage::disk($this->disk())->response(
            $image->path,
            'image-'.$image->uuid.'.'.pathinfo($image->path, PATHINFO_EXTENSION),
            [
                'Content-Type'           => $image->mime,
                'Cache-Control'          => 'private, max-age=31536000, immutable',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    // Le contenu du fichier, `null` s'il a disparu du disque
    public function contents(MassSlideImage $image): ?string
    {
        return Storage::disk($this->disk())->get($image->path);
    }

    /**
     * Un échec (disque indisponible) ne bloque pas la suppression, déjà validée : il est journalisé, pour retrouver les
     * fichiers restés sur le disque
     *
     * @param  list<string>  $paths
     */
    public function deleteFiles(array $paths): void
    {
        if ($paths !== [] && !Storage::disk($this->disk())->delete($paths)) {
            Log::warning('Images des diapositives : fichiers non supprimés du disque.', ['disk' => $this->disk(), 'paths' => $paths,]);
        }
    }
}
