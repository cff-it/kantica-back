<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

// Migration 2026_12_02_000011 (KAN-107) : les sept types de partie deviennent la structure des messes, et les parties des
// messes existantes, des éléments chantés dans leur ordre ; `prayer_id` et `antiphon` sont retirés
class MassStructureMigrationTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const array ORIGINAL = ['Entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion', 'Envoi',];

    // Retour arrière : les sept parties de KAN-21, à leur place, sans les colonnes de la structure
    public function test_going_back_restores_the_seven_parts(): void
    {
        $this->migration()->down();

        $this->assertSame(self::ORIGINAL, DB::table('mass_part_types')->orderBy('position')->pluck('name')->all());
        $this->assertSame(range(1, 7), DB::table('mass_part_types')->orderBy('position')->pluck('position')->all());
        $this->assertFalse(Schema::hasColumn('mass_part_types', 'kind'));
        $this->assertFalse(Schema::hasColumn('mass_parts', 'label'));
        $this->assertTrue(Schema::hasColumn('mass_parts', 'antiphon'));
    }

    // Les messes existantes gardent leurs sept parties, devenues des éléments chantés dans leur ordre, avec leurs chants ;
    // « Entrée » devient « Chant d'entrée » et « Communion », « Communion (chant 1) », sous le même identifiant
    public function test_existing_masses_keep_their_parts_as_sung_elements(): void
    {
        // Sous SQLite, ajouter une clé étrangère reconstruit la table ; dans la transaction d'un test, Laravel ne peut pas couper
        // les clés étrangères pendant la reconstruction (`PRAGMA foreign_keys` y est sans effet) et la cascade viderait les
        // parties. La base de dev, la préprod et la CI sont sous PostgreSQL, sans reconstruction
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Reconstruction de table SQLite dans une transaction : à vérifier sous PostgreSQL (CI).');
        }

        $migration = $this->migration();
        $migration->down();
        $types = DB::table('mass_part_types')->pluck('id', 'name');
        $massId = DB::table('masses')->insertGetId(['uuid' => (string) Str::uuid(), 'date' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),]);
        // Créées dans le désordre des types : la place suit l'ordre de création, comme avant
        $parts = [];

        foreach (self::ORIGINAL as $name) {
            $parts[$name] = DB::table('mass_parts')->insertGetId([
                'uuid'              => (string) Str::uuid(),
                'mass_id'           => $massId,
                'mass_part_type_id' => $types[$name],
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        }

        $song = $this->createSong('Venez, divin Messie');
        DB::table('mass_songs')->insert(['mass_part_id' => $parts['Entrée'], 'song_id' => $song->id,]);

        $migration->up();

        $this->assertSame(self::STRUCTURE_LABELS, DB::table('mass_part_types')->orderBy('position')->pluck('name')->all());
        $this->assertSame($types['Entrée'], DB::table('mass_part_types')->where('name', 'Chant d\'entrée')->value('id'));
        $this->assertSame($types['Communion'], DB::table('mass_part_types')->where('name', 'Communion (chant 1)')->value('id'));
        $rows = DB::table('mass_parts')->where('mass_id', $massId)->orderBy('position')->get();
        $this->assertSame(
            ['Chant d\'entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion (chant 1)', 'Envoi',],
            $rows->pluck('label')->all(),
        );
        $this->assertSame(range(1, 7), $rows->pluck('position')->map(fn ($position) => (int) $position)->all());
        $this->assertSame(['chant',], $rows->pluck('kind')->unique()->values()->all());
        $this->assertSame(
            DB::table('song_categories')->where('family', 'ordinary')->where('name', 'Kyrie')->value('id'),
            $rows[1]->song_category_id,
        );
        $this->assertSame($song->id, DB::table('mass_songs')->where('mass_part_id', $parts['Entrée'])->value('song_id'));
        $this->assertFalse(Schema::hasColumn('mass_parts', 'prayer_id'));
        $this->assertFalse(Schema::hasColumn('mass_parts', 'antiphon'));
    }

    // Une prière ou une antienne déjà saisie (aucune route ne l'a jamais permis) arrête la migration, sans rien changer
    public function test_the_migration_stops_on_a_filled_antiphon(): void
    {
        $migration = $this->migration();
        $migration->down();
        $massId = DB::table('masses')->insertGetId(['uuid' => (string) Str::uuid(), 'date' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),]);
        DB::table('mass_parts')->insert([
            'uuid'              => (string) Str::uuid(),
            'mass_id'           => $massId,
            'mass_part_type_id' => DB::table('mass_part_types')->where('name', 'Kyrie')->value('id'),
            'antiphon'          => 'Rorate caeli',
        ]);

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser une antienne saisie.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                '1 partie(s) de messe ont une prière ou une antienne, que la structure des messes retire : à reprendre à la main avant de migrer.',
                $exception->getMessage(),
            );
        }

        $this->assertFalse(Schema::hasColumn('mass_part_types', 'kind'));
        $this->assertSame(7, DB::table('mass_part_types')->count());
    }

    // Une messe créée avec la structure a des éléments sans équivalent avant elle : le retour arrière s'arrête, sans rien changer
    public function test_going_back_stops_when_masses_have_new_elements(): void
    {
        $this->seed(RoleSeeder::class);
        $this->createMass($this->userWithRole(RoleName::Member));

        try {
            $this->migration()->down();
            $this->fail('Le retour arrière aurait dû refuser les éléments ajoutés par la structure.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                '14 élément(s) de messe n\'existaient pas avant la structure des messes : à retirer avant de revenir en arrière.',
                $exception->getMessage(),
            );
        }

        $this->assertTrue(Schema::hasColumn('mass_parts', 'label'));
        $this->assertSame(21, DB::table('mass_part_types')->count());
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_02_000011_turn_mass_part_types_into_mass_structure.php');
    }
}
