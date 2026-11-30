<?php

namespace App\Repositories;

use App\Models\SongTheme;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class SongThemeRepository
{
    // Index unique de `song_themes.name` (migration 2026_11_30_000000, KAN-23)
    public const string NAME_UNIQUE_INDEX = 'song_themes_name_unique';

    // Thèmes dans l'ordre de leur création : les thèmes de départ dans l'ordre de l'année liturgique, puis ceux de l'admin
    public function all(): Collection
    {
        return SongTheme::orderBy('id')->get();
    }

    public function findById(int $id): SongTheme
    {
        return SongTheme::findOrFail($id);
    }

    public function create(array $data): SongTheme
    {
        return SongTheme::create($data);
    }

    public function update(SongTheme $theme, array $data): SongTheme
    {
        $theme->update($data);

        return $theme->fresh();
    }

    // Le nom est-il déjà pris par un autre thème, sans tenir compte de la casse ni des accents (« noël », « NOEL » et
    // « Noël »), ni de la forme Unicode (« ë » composé ou « e » suivi du tréma) ? Comparaison en PHP, comme la recherche du
    // répertoire (`Str::ascii`) : LOWER() de SQLite ignore les lettres accentuées. Les thèmes d'une chorale tiennent en
    // quelques lignes
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return SongTheme::query()
            ->when($exceptId !== null, fn ($themes) => $themes->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower($name));
    }

    // La violation d'unicité vient-elle de l'index de `song_themes.name` ? Son nom sous PostgreSQL, la colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'song_themes.name');
    }
}
