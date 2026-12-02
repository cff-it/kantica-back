<?php

namespace App\Actions\User;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\UserPreferences;
use Illuminate\Support\Facades\DB;

// Préférences du compte connecté (KAN-103) : les clés envoyées remplacent les siennes, les autres restent. Le compte est
// verrouillé avant d'être relu : deux enregistrements simultanés (le thème depuis la barre latérale, la liste depuis
// « Préférences ») passent l'un après l'autre, sans que le second efface le premier
readonly class UpdatePreferencesAction
{
    public function __construct(private UserRepository $users) {}

    /**
     * @param  array<string, mixed>  $changes
     * @return array{song_list_columns: list<string>, theme: string|null, lyrics_size: int|null}
     */
    public function __invoke(User $user, array $changes): array
    {
        return DB::transaction(function () use ($user, $changes): array {
            $preferences = [...UserPreferences::withDefaults($this->users->preferencesForUpdate($user)), ...$changes,];
            $this->users->savePreferences($user, $preferences);

            return $preferences;
        });
    }
}
