<?php

namespace App\Actions\User;

use App\Models\User;
use App\Support\UserPreferences;

// Préférences du compte connecté (KAN-103), complétées par les valeurs par défaut
readonly class ShowPreferencesAction
{
    /**
     * @return array{song_list_columns: list<string>, theme: string|null, lyrics_size: int|null, attendance_view: string|null}
     */
    public function __invoke(User $user): array
    {
        return UserPreferences::withDefaults($user->preferences);
    }
}
