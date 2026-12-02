<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\UpdateSongDTO;
use App\Repositories\SongRepository;
use Illuminate\Validation\Rule;

class UpdateSongRequest extends SongRequest
{
    // Le cantique est lu ici, avant la validation, volontairement (une lecture par clé primaire) : un cantique inconnu donne
    // un 404 même quand `sections` est invalide, au lieu d'un 422 de la règle `exists` sur des sections qui n'appartiennent
    // à personne. Le rôle est déjà contrôlé avec la classe par la route, donc un non-admin reçoit un 403 avant tout 404.
    public function authorize(SongRepository $songs): bool
    {
        return $this->user()->can('update', $songs->findById((int) $this->route('song')));
    }

    // `sections` absent ou `null` laisse les sections inchangées ; une liste, elle, ne peut pas être vide (KAN-13)
    protected function sectionsPresenceRules(): array
    {
        return ['nullable',];
    }

    // Une section envoyée avec son identifiant doit appartenir à ce cantique, sans apparaître deux fois
    protected function sectionIdRules(): array
    {
        return [
            'nullable',
            'integer',
            'distinct',
            Rule::exists('song_sections', 'id')->where('song_id', (int) $this->route('song')),
        ];
    }

    public function toDTO(): UpdateSongDTO
    {
        return new UpdateSongDTO(
            id: (int) $this->route('song'),
            title: $this->input('title'),
            author: $this->input('author'),
            reference: $this->input('reference'),
            notes: $this->input('notes'),
            // Clé absente : noms usuels inchangés, comme les catégories (KAN-98)
            aliases: $this->has('aliases') ? $this->aliases() : null,
            // Clé absente : messe chantée inchangée (KAN-99) ; `null` : plus aucune
            setsMassSetting: $this->has('mass_setting_id'),
            massSettingId: $this->massSettingId(),
            // Clé absente : liens inchangés (KAN-100)
            linkUrls: $this->has('links') ? $this->linkUrls() : null,
            sections: $this->sections(),
            // Clé absente : thèmes inchangés, comme les sections (un client qui ne les connaît pas ne les efface pas) ;
            // `null` ou `[]` : plus aucun thème
            categoryIds: $this->has('category_ids') ? $this->categoryIds() : null,
            // Même règle pour les livrets (KAN-96) : clé absente, pages inchangées
            librettoPages: $this->has('libretti') ? $this->librettoPages() : null,
        );
    }
}
