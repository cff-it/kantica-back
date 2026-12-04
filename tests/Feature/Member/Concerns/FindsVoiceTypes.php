<?php

namespace Tests\Feature\Member\Concerns;

use App\Models\Voice;
use App\Models\VoiceGroup;

trait FindsVoiceTypes
{
    // Identifiant d'un type de voix (KAN-116) dans son pupitre : « Léger », « Lyrique » et « Dramatique » existent en soprano
    // et en ténor, le nom seul ne suffit pas. Les pupitres doivent être seedés (VoiceSeeder crée les types de départ)
    protected function voiceTypeId(string $voiceGroup, string $name): int
    {
        return Voice::where('vocal_group_id', VoiceGroup::where('abbreviation', $voiceGroup)->value('id'))
            ->where('name', $name)
            ->firstOrFail()
            ->id;
    }
}
