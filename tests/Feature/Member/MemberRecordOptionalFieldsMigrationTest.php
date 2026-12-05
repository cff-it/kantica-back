<?php

namespace Tests\Feature\Member;

use App\Models\User;
use App\Models\UserEmergencyContact;
use App\Models\UserProfile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Migration qui rend facultatifs l'email du compte, le pupitre de la fiche et le nom du contact d'urgence (correction hors
 * ticket du 5 décembre 2026 : un membre s'ajoute avec son nom et son prénom seulement). Son retour en arrière s'arrête, en
 * les listant, tant que des fiches n'ont pas ces valeurs.
 */
class MemberRecordOptionalFieldsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'migrations/2026_12_05_980001_make_member_record_fields_optional.php';

    public function test_the_mail_the_pupitre_and_the_contact_name_are_optional(): void
    {
        $this->assertTrue($this->isNullable('users', 'mail'));
        $this->assertTrue($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertTrue($this->isNullable('user_emergency_contacts', 'contact_name'));
    }

    public function test_the_rollback_stops_and_lists_the_records_to_complete_before_any_change(): void
    {
        $withoutMail = User::factory()->create(['last_name' => 'Rakoto', 'mail' => null,]);
        $withoutPupitre = User::factory()->create(['last_name' => 'Rabe',]);
        UserProfile::create(['user_id' => $withoutPupitre->id,]);
        UserEmergencyContact::create(['user_id' => $withoutPupitre->id, 'contact_phone' => '034 00 000 02',]);

        try {
            (require database_path(self::MIGRATION))->down();
            $this->fail('Le retour en arrière aurait dû s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Fiches à compléter avant le retour en arrière : '
                ."comptes sans adresse email (Rakoto n° {$withoutMail->id}) ; "
                ."fiches sans pupitre (Rabe n° {$withoutPupitre->id}) ; "
                ."contacts d'urgence sans nom (Rabe n° {$withoutPupitre->id}).",
                $exception->getMessage(),
            );
        }

        // Rien n'a changé
        $this->assertTrue($this->isNullable('users', 'mail'));
        $this->assertTrue($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertTrue($this->isNullable('user_emergency_contacts', 'contact_name'));
        $this->assertNull($withoutMail->refresh()->mail);
    }

    // Sans fiche incomplète, les trois colonnes redeviennent obligatoires, puis facultatives. Changer une colonne la redéfinit
    // entière (et, sous SQLite, reconstruit la table) : clés étrangères et index, l'unicité de l'email comprise, restent ceux
    // d'avant après le retour en arrière comme après la migration, et la base les applique toujours (revue de la PR). Base
    // vide : sous SQLite, la reconstruction de `users` viderait par la cascade les tables liées dans la transaction du test
    public function test_the_rollback_makes_the_columns_required_again_then_the_migration_makes_them_optional(): void
    {
        $migration = require database_path(self::MIGRATION);
        $constraints = $this->constraints();
        $this->assertContains(
            ['columns' => ['voice_group_id',], 'foreign_table' => 'voice_groups', 'foreign_columns' => ['id',], 'on_delete' => 'restrict',],
            array_map(
                fn (array $key) => Arr::only($key, ['columns', 'foreign_table', 'foreign_columns', 'on_delete',]),
                $constraints['user_profiles']['foreign_keys'],
            ),
        );
        $this->assertTrue(collect($constraints['users']['indexes'])->contains(
            fn (array $index) => $index['columns'] === ['mail',] && $index['unique'],
        ));

        $migration->down();

        $this->assertFalse($this->isNullable('users', 'mail'));
        $this->assertFalse($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertFalse($this->isNullable('user_emergency_contacts', 'contact_name'));
        $this->assertSame($constraints, $this->constraints());
        $this->assertConstraintsApplied();

        $migration->up();

        $this->assertTrue($this->isNullable('users', 'mail'));
        $this->assertTrue($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertTrue($this->isNullable('user_emergency_contacts', 'contact_name'));
        $this->assertSame($constraints, $this->constraints());
        $this->assertConstraintsApplied();

        // Plusieurs comptes peuvent ne pas avoir d'email
        User::factory()->count(2)->create(['mail' => null,]);
        $this->assertSame(2, User::whereNull('mail')->count());
    }

    private function isNullable(string $table, string $column): bool
    {
        return collect(Schema::getColumns($table))->firstWhere('name', $column)['nullable'];
    }

    /**
     * Clés étrangères et index des trois tables touchées : ce que la migration ne doit pas changer.
     *
     * @return array<string, array{foreign_keys: list<array<string, mixed>>, indexes: list<array<string, mixed>>}>
     */
    private function constraints(): array
    {
        return collect(['users', 'user_profiles', 'user_emergency_contacts',])
            ->mapWithKeys(fn (string $table) => [$table => [
                'foreign_keys' => collect(Schema::getForeignKeys($table))
                    ->map(fn (array $key) => Arr::only(
                        $key,
                        ['name', 'columns', 'foreign_table', 'foreign_columns', 'on_update', 'on_delete',],
                    ))
                    ->sortBy(fn (array $key) => implode(',', $key['columns']))
                    ->values()
                    ->all(),
                'indexes' => collect(Schema::getIndexes($table))
                    ->map(fn (array $index) => Arr::only($index, ['name', 'columns', 'unique', 'primary',]))
                    ->sortBy('name')
                    ->values()
                    ->all(),
            ],])
            ->all();
    }

    // La base refuse un pupitre qui n'existe pas (clé étrangère) et un email déjà pris (index unique). Chaque essai passe par
    // un point de sauvegarde : son échec n'interrompt pas la transaction du test sous PostgreSQL, et rien n'en reste
    private function assertConstraintsApplied(): void
    {
        $this->assertRefused('foreign key', function () {
            $user = User::factory()->create();
            UserProfile::create(['user_id' => $user->id, 'voice_group_id' => 999999,]);
        });

        $this->assertRefused('unique', fn () => User::factory()->count(2)->create(['mail' => 'hanta@example.com',]));
    }

    private function assertRefused(string $violation, callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail("L'écriture aurait dû être refusée ({$violation}).");
        } catch (QueryException $exception) {
            $this->assertStringContainsStringIgnoringCase($violation, $exception->getMessage());
        }
    }
}
