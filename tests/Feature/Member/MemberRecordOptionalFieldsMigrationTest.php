<?php

namespace Tests\Feature\Member;

use App\Models\User;
use App\Models\UserEmergencyContact;
use App\Models\UserProfile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    // Sans fiche incomplète, les trois colonnes redeviennent obligatoires, puis facultatives. Base vide : sous SQLite, changer
    // une colonne reconstruit la table, et la cascade viderait les tables liées dans la transaction du test
    public function test_the_rollback_makes_the_columns_required_again_then_the_migration_makes_them_optional(): void
    {
        $migration = require database_path(self::MIGRATION);

        $migration->down();

        $this->assertFalse($this->isNullable('users', 'mail'));
        $this->assertFalse($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertFalse($this->isNullable('user_emergency_contacts', 'contact_name'));

        $migration->up();

        $this->assertTrue($this->isNullable('users', 'mail'));
        $this->assertTrue($this->isNullable('user_profiles', 'voice_group_id'));
        $this->assertTrue($this->isNullable('user_emergency_contacts', 'contact_name'));

        // L'email reste unique, et plusieurs comptes peuvent ne pas en avoir
        User::factory()->count(2)->create(['mail' => null,]);
        User::factory()->create(['mail' => 'hanta@example.com',]);
        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['mail' => 'hanta@example.com',]);
    }

    private function isNullable(string $table, string $column): bool
    {
        return collect(Schema::getColumns($table))->firstWhere('name', $column)['nullable'];
    }
}
