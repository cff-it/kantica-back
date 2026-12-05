<?php

namespace App\Http\Requests\User;

use App\Enums\SongListColumn;
use App\Support\UserPreferences;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Préférences du compte connecté (KAN-103) : seules les clés envoyées changent, les autres restent ; une clé inconnue est
// refusée. Le compte est toujours celui du jeton (aucun identifiant dans l'adresse)
class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'song_list_columns'   => ['sometimes', 'array', 'list', 'max:'.count(SongListColumn::cases()),],
            'song_list_columns.*' => ['string', 'distinct', Rule::enum(SongListColumn::class),],
            'theme'               => ['sometimes', 'nullable', Rule::in(['light', 'dark',]),],
            'lyrics_size'         => ['sometimes', 'nullable', 'integer', 'min:'.UserPreferences::LYRICS_SIZE_MIN, 'max:'.UserPreferences::LYRICS_SIZE_MAX,],
            'attendance_view'     => ['sometimes', 'nullable', Rule::in(UserPreferences::ATTENDANCE_VIEWS),],
        ];
    }

    public function messages(): array
    {
        return [
            'song_list_columns.array'      => 'Les informations de la liste doivent être envoyées sous forme de liste.',
            'song_list_columns.list'       => 'Les informations de la liste doivent être envoyées sous forme de liste.',
            'song_list_columns.max'        => 'Il y a trop d\'informations dans la liste.',
            'song_list_columns.*.string'   => 'Cette information de la liste n\'existe pas.',
            'song_list_columns.*.enum'     => 'Cette information de la liste n\'existe pas.',
            'song_list_columns.*.distinct' => 'Cette information est déjà dans la liste.',
            'theme.in'                     => 'Le thème doit être clair ou sombre.',
            'lyrics_size.integer'          => 'La taille du texte doit être un nombre entier.',
            'lyrics_size.min'              => 'La taille du texte doit être comprise entre -3 et 4.',
            'lyrics_size.max'              => 'La taille du texte doit être comprise entre -3 et 4.',
            'attendance_view.in'           => 'La vue de la saisie des présences doit être « Inscrits » ou « Toute la chorale ».',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach (array_diff(array_keys($this->all()), UserPreferences::KEYS) as $key) {
                    $validator->errors()->add((string) $key, 'Cette préférence n\'existe pas.');
                }
            },
        ];
    }

    /**
     * Les préférences envoyées, et elles seules. La taille du texte est rangée en entier même envoyée en chaîne (« 3 »),
     * que la règle `integer` accepte : la réponse annonce un entier (revue de la PR)
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = array_intersect_key($this->validated(), array_flip(UserPreferences::KEYS));

        if (isset($changes['lyrics_size'])) {
            $changes['lyrics_size'] = (int) $changes['lyrics_size'];
        }

        return $changes;
    }
}
