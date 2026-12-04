<?php

namespace Tests\Feature\Member;

use App\Models\User;
use App\Models\UserProfile;
use App\Models\Voice;
use App\Models\VoiceGroup;
use App\Repositories\VoiceRepository;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

// Migration des voix précises (S1, S2…) en types de voix (KAN-116, décisions du cadrage du lot 7) : chaque pupitre reçoit ses
// types de départ, les voix précises qu'aucune fiche ne porte sont retirées, un nom n'existe qu'une fois par pupitre
class VoiceTypesMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // État d'avant KAN-116 : les quatre pupitres et leurs voix S1, S2, A1… (le down() de la migration les recrée)
        $this->seed(VoiceSeeder::class);
        $this->migration()->down();
    }

    public function test_the_rollback_state_is_the_one_before_kan_116(): void
    {
        $this->assertSame(['S1', 'S2',], $this->typesOf('S'));
        $this->assertSame(['B1', 'B2',], $this->typesOf('B'));
        $this->assertSame(8, Voice::count());
    }

    // S1, S2… qu'aucune fiche ne porte partent ; celles qu'une fiche porte restent des types, que l'admin renomme ou retire
    public function test_unused_precise_voices_are_removed_and_each_pupitre_receives_its_starting_types(): void
    {
        $profile = $this->profileWith('A', 'A2');

        $this->migration()->up();

        $this->assertSame(['Léger', 'Lyrique', 'Dramatique',], $this->typesOf('S'));
        $this->assertSame(['A2', 'Mezzo-soprano', 'Alto', 'Contralto',], $this->typesOf('A'));
        $this->assertSame(['Léger', 'Lyrique', 'Dramatique',], $this->typesOf('T'));
        $this->assertSame(['Baryton', 'Basse chantante', 'Basse profonde',], $this->typesOf('B'));
        // La fiche garde sa voix, devenue un type
        $this->assertSame('A2', $profile->fresh()->voice->name);
    }

    // Un type déjà là sous une autre casse ou sans accent n'est pas ajouté une seconde fois ; un autre nom reste
    public function test_a_type_already_there_is_not_added_twice(): void
    {
        $this->addType('A', 'alto');
        $this->addType('T', 'LEGER');
        $this->addType('B', 'Basse noble');

        $this->migration()->up();

        $this->assertSame(['alto', 'Mezzo-soprano', 'Contralto',], $this->typesOf('A'));
        $this->assertSame(['LEGER', 'Lyrique', 'Dramatique',], $this->typesOf('T'));
        $this->assertSame(['Basse noble', 'Baryton', 'Basse chantante', 'Basse profonde',], $this->typesOf('B'));
    }

    // Deux voix de même nom dans un pupitre empêcheraient l'index unique : la migration s'arrête en les listant, sans rien changer
    public function test_the_migration_stops_on_duplicate_names_within_a_pupitre(): void
    {
        $this->addType('S', 'S1');

        try {
            $this->migration()->up();
            $this->fail('La migration aurait dû s\'arrêter sur les voix en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Voix en double dans un même pupitre, à corriger avant la migration : S : S1.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(['S1', 'S2', 'S1',], $this->typesOf('S'));
        $this->assertSame(['A1', 'A2',], $this->typesOf('A'));
    }

    // Index unique en filet : un nom une fois par pupitre, le même nom permis dans un autre pupitre ; sa violation est reconnue
    public function test_a_name_exists_only_once_per_pupitre(): void
    {
        $this->migration()->up();
        $this->addType('T', 'Haute-contre');

        try {
            // Dans un point de sauvegarde : sous PostgreSQL, l'erreur annulerait sinon toute la transaction du test
            DB::transaction(fn () => $this->addType('S', 'Léger'));
            $this->fail('Le doublon aurait dû être refusé par l\'index unique.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertTrue(app(VoiceRepository::class)->isTypeNameViolation($exception));
        }

        $this->assertSame(['Léger', 'Lyrique', 'Dramatique', 'Haute-contre',], $this->typesOf('T'));
    }

    // Retour arrière : S1, S2… reviennent, les types de départ qu'aucune fiche ne porte partent, l'index aussi
    public function test_the_rollback_restores_the_precise_voices_and_keeps_the_types_in_use(): void
    {
        $this->migration()->up();
        $profile = $this->profileWith('A', 'Contralto');

        $this->migration()->down();

        // Dans l'ordre de création : le type gardé, puis les voix recréées
        $this->assertSame(['Contralto', 'A1', 'A2',], $this->typesOf('A'));
        $this->assertSame(['S1', 'S2',], $this->typesOf('S'));
        $this->assertSame('Contralto', $profile->fresh()->voice->name);

        // Sans l'index, deux voix de même nom passent de nouveau
        $this->addType('S', 'S1');
        $this->assertSame(['S1', 'S2', 'S1',], $this->typesOf('S'));
    }

    /**
     * @return list<string> les types du pupitre, dans l'ordre de création
     */
    private function typesOf(string $voiceGroup): array
    {
        return Voice::where('vocal_group_id', $this->groupId($voiceGroup))->orderBy('id')->pluck('name')->all();
    }

    private function addType(string $voiceGroup, string $name): void
    {
        DB::table('voices')->insert([
            'vocal_group_id' => $this->groupId($voiceGroup),
            'name'           => $name,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    private function profileWith(string $voiceGroup, string $voice): UserProfile
    {
        return UserProfile::create([
            'user_id'        => User::factory()->create()->id,
            'voice_group_id' => $this->groupId($voiceGroup),
            'voice_id'       => Voice::where('vocal_group_id', $this->groupId($voiceGroup))->where('name', $voice)->value('id'),
            'phone'          => '034 12 345 67',
        ]);
    }

    private function groupId(string $voiceGroup): int
    {
        return VoiceGroup::where('abbreviation', $voiceGroup)->value('id');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_000004_turn_voices_into_voice_types.php');
    }
}
