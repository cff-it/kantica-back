<?php

namespace App\Actions\Member;

use App\Models\VoiceGroup;
use App\Repositories\VoiceRepository;
use Illuminate\Database\Eloquent\Collection;

// Types de voix de chaque pupitre (KAN-116) : choix du type sur la fiche d'un membre, écran « Types de voix » de l'admin
readonly class ListVoiceTypesAction
{
    public function __construct(private VoiceRepository $voices) {}

    /**
     * @return Collection<int, VoiceGroup>
     */
    public function __invoke(): Collection
    {
        return $this->voices->groupsWithTypes();
    }
}
