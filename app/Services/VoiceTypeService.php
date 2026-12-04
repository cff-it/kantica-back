<?php

namespace App\Services;

use App\Models\VoiceGroup;
use App\Repositories\VoiceRepository;
use Illuminate\Validation\ValidationException;

/**
 * Type de voix à écrire sur une fiche (KAN-116), lu dans la transaction qui l'écrit, verrouillé en partage jusqu'à la fin : un
 * type retiré ou renommé par l'admin entre la validation de la requête et l'écriture donne un 422 plutôt qu'une clé étrangère
 * vers une ligne disparue (erreur 500), et sa suppression attend que la fiche soit écrite.
 */
readonly class VoiceTypeService
{
    public function __construct(private VoiceRepository $voices) {}

    // Le type choisi par son nom dans le pupitre, ou null sans type ; `field` : clé de l'erreur (`voice` sur la fiche)
    public function chosen(VoiceGroup $voiceGroup, ?string $name, string $field = 'voice'): ?int
    {
        if ($name === null) {
            return null;
        }

        return $this->voices->findTypeInGroupForShare($voiceGroup->id, $name)?->id
            ?? throw ValidationException::withMessages([
                $field => 'Ce type de voix vient d\'être retiré ou renommé : rechargez la fiche.',
            ]);
    }

    // Le type gardé par une fiche (pupitre inchangé, type non envoyé) : null s'il a été retiré entre-temps
    public function kept(?int $voiceId): ?int
    {
        return $voiceId !== null && $this->voices->typeStillExistsForShare($voiceId) ? $voiceId : null;
    }
}
