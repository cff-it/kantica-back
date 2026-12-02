<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Noms usuels d'un chant (KAN-98) : saisis avec le chant (`aliases`), renvoyés par la fiche ; la recherche du répertoire (et
// donc le choix d'un chant dans une messe) les couvre, et chaque ligne trouvée par un nom usuel le porte (`matched_alias`)
class SongAliasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_admin_adds_a_song_with_its_usual_names(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload([' Minuit, chrétiens ', 'Cantique de Noël',]))
            ->assertCreated()
            ->assertJsonPath('data.aliases', ['Minuit, chrétiens', 'Cantique de Noël',]);

        $this->assertSame(['Minuit, chrétiens', 'Cantique de Noël',], Song::find($response->json('data.id'))->aliases);
    }

    // Sans `aliases`, les noms usuels restent ; `[]` ou `null` les retirent ; une liste les remplace
    public function test_the_usual_names_are_replaced_kept_or_removed(): void
    {
        $song = Song::create(['title' => 'Cantique de Noël', 'aliases' => ['Minuit, chrétiens',],]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Cantique de Noël (Adam)',])
            ->assertOk()
            ->assertJsonPath('data.aliases', ['Minuit, chrétiens',]);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Cantique de Noël', 'aliases' => ['Minuit chrétiens', 'O Holy Night',],])
            ->assertOk()
            ->assertJsonPath('data.aliases', ['Minuit chrétiens', 'O Holy Night',]);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Cantique de Noël', 'aliases' => [],])
            ->assertOk()
            ->assertJsonPath('data.aliases', []);

        $song->update(['aliases' => ['Minuit, chrétiens',],]);
        $this->putJson("/api/songs/{$song->id}", ['title' => 'Cantique de Noël', 'aliases' => null,])
            ->assertOk()
            ->assertJsonPath('data.aliases', []);
    }

    // Un chant enregistré avant la colonne, ou créé sans noms usuels, en a une liste vide
    public function test_a_song_without_usual_names_has_an_empty_list(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $legacy = Song::create(['title' => 'Kyrie',]);
        DB::table('songs')->where('id', $legacy->id)->update(['aliases' => null,]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")->assertOk()->assertJsonPath('data.aliases', []);
        $this->getJson("/api/songs/{$legacy->id}")->assertOk()->assertJsonPath('data.aliases', []);
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}> noms envoyés, champ, message
     */
    public static function invalidAliases(): array
    {
        return [
            'pas une liste'   => ['Minuit, chrétiens', 'aliases', 'Les noms usuels doivent être envoyés sous forme de liste.',],
            'objet JSON'      => [['a' => 'Minuit, chrétiens', 'b' => 'Minuit, chrétiens',], 'aliases', 'Les noms usuels doivent être envoyés sous forme de liste.',],
            'trop de noms'    => [array_map(fn (int $n) => 'Nom '.$n, range(1, 11)), 'aliases', 'Un chant ne peut pas avoir plus de 10 noms usuels.',],
            'nom vide'        => [['Minuit, chrétiens', '',], 'aliases.1', 'Un nom usuel ne peut pas être vide.',],
            'nom en espaces'  => [['   ',], 'aliases.0', 'Un nom usuel ne peut pas être vide.',],
            'nom trop long'   => [[str_repeat('a', 256),], 'aliases.0', 'Un nom usuel ne peut pas dépasser 255 caractères.',],
            'nom en nombre'   => [[12,], 'aliases.0', 'Un nom usuel doit être un texte.',],
            'même nom'        => [['Minuit, chrétiens', 'Minuit, chrétiens',], 'aliases.1', 'Ce nom usuel est déjà dans la liste.',],
            'casse et accents' => [['Minuit, chrétiens', 'MINUIT, CHRETIENS',], 'aliases.1', 'Ce nom usuel est déjà dans la liste.',],
        ];
    }

    #[DataProvider('invalidAliases')]
    public function test_invalid_usual_names_are_refused(mixed $aliases, string $field, string $message): void
    {
        $song = Song::create(['title' => 'Cantique de Noël', 'aliases' => ['O Holy Night',],]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload($aliases))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->putJson("/api/songs/{$song->id}", ['title' => 'Cantique de Noël', 'aliases' => $aliases,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame(1, Song::count());
        $this->assertSame(['O Holy Night',], $song->fresh()->aliases);
    }

    public function test_ten_usual_names_are_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(array_map(fn (int $n) => 'Nom '.$n, range(1, 10))))
            ->assertCreated()
            ->assertJsonCount(10, 'data.aliases');
    }

    // La recherche couvre les noms usuels, sans casse ni accents ; la ligne porte le nom usuel qui l'a fait trouver
    public function test_the_search_finds_a_song_by_its_usual_name(): void
    {
        Song::create(['title' => 'Cantique de Noël', 'author' => 'Adolphe Adam', 'aliases' => ['Minuit, chrétiens', 'O Holy Night',],]);
        Song::create(['title' => 'Gloria',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=minuit chretiens')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Cantique de Noël',])
            ->assertJsonPath('data.0.matched_alias', 'Minuit, chrétiens');

        $this->getJson('/api/songs?search=HOLY')
            ->assertOk()
            ->assertJsonPath('data.0.matched_alias', 'O Holy Night');
    }

    // Trouvé par son titre ou son auteur, le chant ne porte pas de nom usuel ; sans recherche non plus
    public function test_no_usual_name_is_shown_when_the_title_or_the_author_suffice(): void
    {
        Song::create(['title' => 'Cantique de Noël', 'author' => 'Adolphe Adam', 'aliases' => ['Minuit, chrétiens',],]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=cantique')->assertOk()->assertJsonPath('data.0.matched_alias', null);
        $this->getJson('/api/songs?search=adam')->assertOk()->assertJsonPath('data.0.matched_alias', null);
        $this->getJson('/api/songs')->assertOk()->assertJsonPath('data.0.matched_alias', null);
    }

    // Les mots cherchés peuvent se répartir entre l'auteur et un nom usuel : la ligne porte ce nom usuel
    public function test_the_terms_can_be_spread_between_the_author_and_a_usual_name(): void
    {
        Song::create(['title' => 'Cantique de Noël', 'author' => 'Adolphe Adam', 'aliases' => ['O Holy Night', 'Minuit, chrétiens',],]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=adam minuit')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Cantique de Noël',])
            ->assertJsonPath('data.0.matched_alias', 'Minuit, chrétiens');
    }

    // Le repli ne prend qu'un nom usuel qui contient au moins un mot cherché : « O Holy Night », placé avant et sans rapport
    // avec « minuit noel », n'est pas montré (revue de la PR)
    public function test_an_unrelated_usual_name_is_not_shown(): void
    {
        Song::create(['title' => 'Minuit', 'aliases' => ['O Holy Night', 'Noël des enfants',],]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=minuit noel')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Minuit',])
            ->assertJsonPath('data.0.matched_alias', 'Noël des enfants');
    }

    // Un mot déjà couvert par le titre ne désigne pas de nom usuel : « Minuit pour tous », placé avant, contient « minuit »,
    // que le titre explique déjà ; c'est « Noël des enfants » qui a fait trouver le chant (revue de la PR)
    public function test_only_the_terms_missing_from_the_title_designate_the_usual_name(): void
    {
        Song::create(['title' => 'Minuit', 'aliases' => ['Minuit pour tous', 'Noël des enfants',],]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=minuit noel')
            ->assertOk()
            ->assertJsonPath('data.0.matched_alias', 'Noël des enfants');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(mixed $aliases): array
    {
        return [
            'title'    => 'Cantique de Noël',
            'sections' => [['type' => 'couplet', 'text' => 'Minuit, chrétiens, c\'est l\'heure solennelle',],],
            'aliases'  => $aliases,
        ];
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }
}
