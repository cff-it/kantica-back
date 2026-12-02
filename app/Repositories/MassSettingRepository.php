<?php

namespace App\Repositories;

use App\Models\MassSetting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class MassSettingRepository
{
    // Index unique du nom, posé par la migration 2026_12_02_000004 (KAN-99)
    public const string NAME_UNIQUE_INDEX = 'mass_settings_name_unique';

    /**
     * Toutes les messes chantées, par nom sans tenir compte de la casse ni des accents (tri en PHP, comme le répertoire),
     * chacune avec ses chants (identifiant et titre, par titre) : l'écran « Messes chantées » montre les groupes et leurs
     * chants. Deux requêtes quel que soit le nombre de messes chantées.
     *
     * @return Collection<int, MassSetting>
     */
    public function all(): Collection
    {
        return MassSetting::query()
            ->withCount('songs')
            ->with(['songs' => fn ($songs) => $songs->select(['id', 'title', 'mass_setting_id',]),])
            ->get()
            ->sortBy(fn (MassSetting $massSetting) => [$this->comparisonKey($massSetting->name), $massSetting->id,])
            ->values();
    }

    public function findById(int $id): MassSetting
    {
        return MassSetting::findOrFail($id);
    }

    // Une messe chantée avec ses chants (`GET /api/mass-settings/{massSetting}`)
    public function findWithSongs(int $id): MassSetting
    {
        return MassSetting::query()
            ->withCount('songs')
            ->with(['songs' => fn ($songs) => $songs->select(['id', 'title', 'mass_setting_id',]),])
            ->findOrFail($id);
    }

    // À appeler dans une transaction : la suppression attend qu'un enregistrement de chant qui pose cette messe chantée se
    // termine (SongRepository::setMassSetting la verrouille en lecture), et inversement
    public function findByIdForUpdate(int $id): MassSetting
    {
        return MassSetting::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): MassSetting
    {
        return MassSetting::create($data)->loadCount('songs')->load(['songs' => fn ($songs) => $songs->select(['id', 'title', 'mass_setting_id',]),]);
    }

    public function update(MassSetting $massSetting, array $data): MassSetting
    {
        $massSetting->update($data);

        return $this->findWithSongs($massSetting->id);
    }

    // Ses chants restent au répertoire, sans messe chantée (clé étrangère `nullOnDelete`)
    public function delete(MassSetting $massSetting): void
    {
        $massSetting->delete();
    }

    // Le nom est-il déjà pris, sans tenir compte de la casse ni des accents ? Comparaison en PHP, comme les livrets
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return MassSetting::query()
            ->when($exceptId !== null, fn ($massSettings) => $massSettings->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index du nom ? Son nom sous PostgreSQL, sa colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'mass_settings.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
}
