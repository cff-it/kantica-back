<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\CreateMassAction;
use App\DTOs\Mass\MassDTO;
use App\Enums\LiturgicalCycle;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\Song;
use App\Models\User;
use Carbon\CarbonImmutable;

// Données des tests de composition (KAN-7, KAN-17) : comptes, messe avec ses sept parties, cantiques et leurs sections
trait ComposesMasses
{
    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }

    private function createMass(User $creator, string $date = '2026-11-29'): Mass
    {
        return app(CreateMassAction::class)(
            new MassDTO(CarbonImmutable::parse($date), '1er dimanche de l\'Avent', LiturgicalCycle::B),
            $creator,
        );
    }

    // Partie de la messe par son nom (Entrée, Kyrie…)
    private function part(Mass $mass, string $name): MassPart
    {
        return $mass->parts()->whereHas('type', fn ($type) => $type->where('name', $name))->firstOrFail();
    }

    /**
     * @param  list<array{0: SectionType, 1?: int|null}>  $sections  [type, numéro saisi] dans l'ordre du répertoire
     */
    private function createSong(string $title, array $sections = []): Song
    {
        $song = Song::create(['title' => $title,]);

        foreach (array_values($sections) as $position => $section) {
            $song->sections()->create([
                'type'     => $section[0],
                'number'   => $section[1] ?? null,
                'lyrics'   => $title.' : '.$section[0]->value.' '.($position + 1),
                'position' => $position,
            ]);
        }

        return $song->load('sections');
    }

    // « Venez, divin Messie » de la maquette : un refrain saisi une fois, puis trois couplets
    private function venezDivinMessie(): Song
    {
        return $this->createSong('Venez, divin Messie', [
            [SectionType::Chorus,],
            [SectionType::Verse,],
            [SectionType::Verse,],
            [SectionType::Verse,],
        ]);
    }
}
