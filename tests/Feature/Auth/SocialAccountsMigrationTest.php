<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Migrations de la connexion par Google et par Facebook (KAN-2) : la table des comptes liés, puis le mot de passe d'un compte
 * devenu facultatif (un compte créé par un fournisseur n'en a pas) et la colonne `users.facebook_id` du MCD retirée.
 */
class SocialAccountsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string ACCOUNTS = 'migrations/2026_12_06_200001_create_user_social_accounts_table.php';

    private const string PASSWORD = 'migrations/2026_12_06_200002_make_user_password_optional.php';

    public function test_linked_accounts_have_their_table(): void
    {
        $this->assertSame(
            ['id', 'user_id', 'provider', 'provider_user_id', 'email', 'name', 'created_at', 'updated_at',],
            Schema::getColumnListing('user_social_accounts'),
        );

        $this->assertSame(
            [['provider', 'provider_user_id',], ['user_id', 'provider',],],
            $this->uniqueIndexes('user_social_accounts'),
        );

        $this->assertSame(
            [['columns' => ['user_id',], 'foreign_table' => 'users', 'foreign_columns' => ['id',], 'on_delete' => 'cascade',],],
            array_map(
                fn (array $key) => Arr::only($key, ['columns', 'foreign_table', 'foreign_columns', 'on_delete',]),
                Schema::getForeignKeys('user_social_accounts'),
            ),
        );

        // Ni jeton du fournisseur ni secret : rien d'autre que de quoi reconnaître le compte et l'afficher
        foreach (['email', 'name',] as $column) {
            $this->assertTrue($this->isNullable('user_social_accounts', $column));
        }
    }

    // Un compte du fournisseur n'est lié qu'à un compte Kantica, qui n'en a qu'un par fournisseur : la base le garantit, même
    // si deux demandes passent le contrôle des actions au même instant. Chaque essai passe par un point de sauvegarde : son
    // échec n'interrompt pas la transaction du test sous PostgreSQL
    public function test_the_database_keeps_one_account_per_identity_and_one_identity_per_provider(): void
    {
        $hanta = User::factory()->create();
        $hery = User::factory()->create();
        $this->link($hanta->id, 'google', 'compte-google');

        $this->assertRefused('unique', fn () => $this->link($hery->id, 'google', 'compte-google'));
        $this->assertRefused('unique', fn () => $this->link($hanta->id, 'google', 'autre-compte-google'));
        $this->assertRefused('foreign key', fn () => $this->link(999999, 'facebook', 'compte-facebook'));

        // Le même identifiant chez un autre fournisseur est une autre identité
        $this->link($hery->id, 'facebook', 'compte-google');
        $this->link($hanta->id, 'facebook', 'compte-facebook');

        $this->assertDatabaseCount('user_social_accounts', 3);
    }

    public function test_the_password_is_optional_and_the_facebook_column_is_gone(): void
    {
        $this->assertTrue($this->isNullable('users', 'password'));
        $this->assertFalse(Schema::hasColumn('users', 'facebook_id'));

        $this->assertNull(User::factory()->create(['password' => null,])->refresh()->password);
    }

    public function test_the_rollback_stops_and_lists_the_accounts_without_password_before_any_change(): void
    {
        $rakoto = User::factory()->create(['last_name' => 'Rakoto', 'password' => null,]);
        User::factory()->create(['last_name' => 'Rabe',]);
        $unnamed = User::factory()->create(['last_name' => null, 'password' => null,]);

        try {
            (require database_path(self::PASSWORD))->down();
            $this->fail('Le retour en arrière aurait dû s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                "Comptes sans mot de passe, à compléter avant le retour en arrière : Rakoto n° {$rakoto->id}, n° {$unnamed->id}.",
                $exception->getMessage(),
            );
        }

        // Rien n'a changé
        $this->assertTrue($this->isNullable('users', 'password'));
        $this->assertFalse(Schema::hasColumn('users', 'facebook_id'));
        $this->assertNull($rakoto->refresh()->password);
    }

    // Sans compte sans mot de passe, le mot de passe redevient obligatoire et `facebook_id` revient, puis la migration les
    // change de nouveau. Changer une colonne la redéfinit entière (et, sous SQLite, reconstruit la table) : les index de
    // `users`, l'unicité de l'adresse et de l'UUID comprise, restent ceux d'avant et la base les applique toujours. Base vide :
    // sous SQLite, la reconstruction de `users` viderait par la cascade les tables liées dans la transaction du test
    public function test_the_rollback_restores_the_columns_then_the_migration_changes_them_again(): void
    {
        $migration = require database_path(self::PASSWORD);
        $constraints = $this->userConstraints();
        $this->assertContains(['mail',], $this->uniqueIndexes('users'));
        $this->assertContains(['uuid',], $this->uniqueIndexes('users'));

        $migration->down();

        $this->assertFalse($this->isNullable('users', 'password'));
        $this->assertTrue(Schema::hasColumn('users', 'facebook_id'));
        $this->assertTrue($this->isNullable('users', 'facebook_id'));
        $this->assertSame($constraints, $this->userConstraints());
        $this->assertRefused('null', fn () => User::factory()->create(['password' => null,]));
        $this->assertRefused('unique', fn () => User::factory()->count(2)->create(['mail' => 'hanta@example.com',]));

        $migration->up();

        $this->assertTrue($this->isNullable('users', 'password'));
        $this->assertFalse(Schema::hasColumn('users', 'facebook_id'));
        $this->assertSame($constraints, $this->userConstraints());
        $this->assertRefused('unique', fn () => User::factory()->count(2)->create(['mail' => 'hanta@example.com',]));

        // Les comptes liés tiennent toujours à leur compte : la clé étrangère vise la table reconstruite
        $user = User::factory()->create(['password' => null,]);
        $this->link($user->id, 'google', 'compte-google');
        $this->assertRefused('foreign key', fn () => $this->link(999999, 'facebook', 'compte-facebook'));
        $user->delete();
        $this->assertDatabaseCount('user_social_accounts', 0);
    }

    public function test_the_table_of_linked_accounts_is_removed_by_its_rollback_and_created_again(): void
    {
        $migration = require database_path(self::ACCOUNTS);

        $migration->down();

        $this->assertFalse(Schema::hasTable('user_social_accounts'));

        $migration->up();

        $this->assertSame(
            [['provider', 'provider_user_id',], ['user_id', 'provider',],],
            $this->uniqueIndexes('user_social_accounts'),
        );
    }

    private function link(int $userId, string $provider, string $providerUserId): void
    {
        DB::table('user_social_accounts')->insert([
            'user_id'          => $userId,
            'provider'         => $provider,
            'provider_user_id' => $providerUserId,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    private function isNullable(string $table, string $column): bool
    {
        return collect(Schema::getColumns($table))->firstWhere('name', $column)['nullable'];
    }

    /**
     * Colonnes de chaque index unique de la table, hors clé primaire, triées.
     *
     * @return list<list<string>>
     */
    private function uniqueIndexes(string $table): array
    {
        return collect(Schema::getIndexes($table))
            ->filter(fn (array $index) => $index['unique'] && !$index['primary'])
            ->pluck('columns')
            ->sortBy(fn (array $columns) => implode(',', $columns))
            ->values()
            ->all();
    }

    /**
     * Index et clés étrangères de `users` : ce que la migration ne doit pas changer.
     *
     * @return array{foreign_keys: list<array<string, mixed>>, indexes: list<array<string, mixed>>}
     */
    private function userConstraints(): array
    {
        return [
            'foreign_keys' => collect(Schema::getForeignKeys('users'))
                ->map(fn (array $key) => Arr::only($key, ['name', 'columns', 'foreign_table', 'foreign_columns', 'on_update', 'on_delete',]))
                ->sortBy(fn (array $key) => implode(',', $key['columns']))
                ->values()
                ->all(),
            'indexes' => collect(Schema::getIndexes('users'))
                ->map(fn (array $index) => Arr::only($index, ['name', 'columns', 'unique', 'primary',]))
                ->sortBy('name')
                ->values()
                ->all(),
        ];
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
