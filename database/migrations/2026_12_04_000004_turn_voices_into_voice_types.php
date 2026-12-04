<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * KAN-116 : les voix précises de chaque pupitre (`voices` : S1, S2, A1…, jamais proposées à l'écran) deviennent ses types de
 * voix (baryton, basse chantante…), que l'admin complète et corrige. Décisions du cadrage du lot 7 (4 décembre 2026) :
 * - chaque pupitre existant reçoit ses types de départ, s'il ne les a pas déjà (sans tenir compte de la casse ni des accents) ;
 * - S1, S2… sont retirées, sauf celles qu'une fiche porte : elles restent des types, que l'admin renomme ou retire ;
 * - un nom n'existe qu'une fois par pupitre (index unique en filet, l'écran le contrôle sans casse ni accents).
 *
 * Un pupitre créé après cette migration (base neuve) reçoit ses types de départ de l'étape « Pupitres et types de voix » de
 * `app:deploy` (SyncVoicesAction). Les listes sont recopiées ici : une migration ne dépend pas du code de l'application.
 */
return new class extends Migration
{
    private const string UNIQUE_INDEX = 'voices_group_name_unique';

    // Types de départ de chaque pupitre, par abréviation, dans l'ordre de la liste
    private const array STARTING_TYPES = [
        'S' => ['Léger', 'Lyrique', 'Dramatique',],
        'A' => ['Mezzo-soprano', 'Alto', 'Contralto',],
        'T' => ['Léger', 'Lyrique', 'Dramatique',],
        'B' => ['Baryton', 'Basse chantante', 'Basse profonde',],
    ];

    public function up(): void
    {
        $this->ensureNoDuplicates();

        DB::transaction(function (): void {
            foreach (DB::table('voice_groups')->orderBy('id')->get(['id', 'abbreviation',]) as $group) {
                $this->removeUnusedLegacyVoices($group);
                $this->addStartingTypes($group);
            }
        });

        Schema::table('voices', function (Blueprint $table) {
            $table->unique(['vocal_group_id', 'name',], self::UNIQUE_INDEX);
        });
    }

    // Retour aux voix S1, S2… de chaque pupitre ; les types de départ qu'aucune fiche ne porte sont retirés, les autres restent
    public function down(): void
    {
        Schema::table('voices', function (Blueprint $table) {
            $table->dropUnique(self::UNIQUE_INDEX);
        });

        DB::transaction(function (): void {
            foreach (DB::table('voice_groups')->orderBy('id')->get(['id', 'abbreviation',]) as $group) {
                DB::table('voices')
                    ->where('vocal_group_id', $group->id)
                    ->whereIn('name', self::STARTING_TYPES[$group->abbreviation] ?? [])
                    ->whereNotExists(fn ($profiles) => $profiles->selectRaw('1')
                        ->from('user_profiles')
                        ->whereColumn('user_profiles.voice_id', 'voices.id'))
                    ->delete();

                foreach ([1, 2,] as $division) {
                    $this->insertIfMissing($group->id, $group->abbreviation.$division);
                }
            }
        });
    }

    // Deux voix de même nom dans un pupitre empêcheraient l'index unique : choisir celle à garder est une décision métier
    private function ensureNoDuplicates(): void
    {
        $duplicates = DB::table('voices')
            ->join('voice_groups', 'voice_groups.id', '=', 'voices.vocal_group_id')
            ->groupBy('voice_groups.abbreviation', 'voices.name')
            ->havingRaw('count(*) > 1')
            ->orderBy('voice_groups.abbreviation')
            ->orderBy('voices.name')
            ->get(['voice_groups.abbreviation', 'voices.name',])
            ->map(fn (object $voice) => $voice->abbreviation.' : '.$voice->name)
            ->all();

        if ($duplicates !== []) {
            throw new RuntimeException(
                'Voix en double dans un même pupitre, à corriger avant la migration : '.implode(', ', $duplicates).'.',
            );
        }
    }

    // S1, S2… (abréviation du pupitre suivie d'un numéro) qu'aucune fiche ne porte
    private function removeUnusedLegacyVoices(object $group): void
    {
        $legacyIds = DB::table('voices')
            ->where('vocal_group_id', $group->id)
            ->whereNotExists(fn ($profiles) => $profiles->selectRaw('1')
                ->from('user_profiles')
                ->whereColumn('user_profiles.voice_id', 'voices.id'))
            ->get(['id', 'name',])
            ->filter(fn (object $voice) => preg_match('/^'.preg_quote($group->abbreviation, '/').'\d+$/', $voice->name) === 1)
            ->pluck('id')
            ->all();

        DB::table('voices')->whereIn('id', $legacyIds)->delete();
    }

    private function addStartingTypes(object $group): void
    {
        foreach (self::STARTING_TYPES[$group->abbreviation] ?? [] as $name) {
            $this->insertIfMissing($group->id, $name);
        }
    }

    // « alto » ou « Alto » déjà là : rien n'est ajouté
    private function insertIfMissing(int $groupId, string $name): void
    {
        $taken = DB::table('voices')
            ->where('vocal_group_id', $groupId)
            ->pluck('name')
            ->contains(fn (string $existing) => $this->comparisonKey($existing) === $this->comparisonKey($name));

        if (!$taken) {
            DB::table('voices')->insert([
                'vocal_group_id' => $groupId,
                'name'           => $name,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
};
