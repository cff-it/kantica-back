<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Enums\SongLinkKind;
use App\Models\LinkType;
use App\Models\Song;
use App\Models\SongLink;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Liens d'un chant (KAN-100) : saisis avec le chant (`links: [{url}]`, https seulement), type déduit de l'adresse (YouTube ou
// autre, décision du cadrage), renvoyés par la fiche ; la liste donne le premier pour le bouton « Écouter »
class SongLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_admin_adds_a_song_with_its_links(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload([
            ['url' => 'https://www.youtube.com/watch?v=abc123',],
            ['url' => ' https://partitions.example.org/gloria ',],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.links.*.url', ['https://www.youtube.com/watch?v=abc123', 'https://partitions.example.org/gloria',])
            ->assertJsonPath('data.links.*.type', ['youtube', 'autre',]);
    }

    // Sans `links`, les liens restent ; une liste les remplace ; `[]` ou `null` les retirent
    public function test_the_links_are_kept_replaced_or_removed(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->postJson('/api/songs', $this->payload([['url' => 'https://youtu.be/abc',],]))->json('data.id');

        $this->putJson("/api/songs/{$id}", ['title' => 'Gloria',])
            ->assertOk()
            ->assertJsonPath('data.links.*.url', ['https://youtu.be/abc',]);

        $this->putJson("/api/songs/{$id}", ['title' => 'Gloria', 'links' => [['url' => 'https://example.org/a',], ['url' => 'https://music.youtube.com/watch?v=x',],],])
            ->assertOk()
            ->assertJsonPath('data.links.*.type', ['autre', 'youtube',]);

        $this->putJson("/api/songs/{$id}", ['title' => 'Gloria', 'links' => [],])->assertOk()->assertJsonPath('data.links', []);
        $this->assertSame(0, SongLink::count());
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public static function invalidLinks(): array
    {
        return [
            'pas une liste'   => ['https://youtu.be/abc', 'links', 'Les liens doivent être envoyés sous forme de liste.',],
            'http'            => [[['url' => 'http://example.org',],], 'links.0.url', 'Le lien doit être une adresse https (https://…).',],
            'pas une adresse' => [[['url' => 'gloria',],], 'links.0.url', 'Le lien doit être une adresse https (https://…).',],
            'script'          => [[['url' => 'javascript:alert(1)',],], 'links.0.url', 'Le lien doit être une adresse https (https://…).',],
            'adresse absente' => [[['label' => 'YouTube',],], 'links.0.url', 'L\'adresse du lien est obligatoire.',],
            'en double'       => [[['url' => 'https://youtu.be/a',], ['url' => 'https://youtu.be/a',],], 'links.1.url', 'Ce lien est déjà dans la liste.',],
            'trop de liens'   => [array_map(fn (int $n) => ['url' => 'https://example.org/'.$n,], range(1, 11)), 'links', 'Un chant ne peut pas avoir plus de 10 liens.',],
            'trop long'       => [[['url' => 'https://example.org/'.str_repeat('a', 2000),],], 'links.0.url', 'L\'adresse du lien ne peut pas dépasser 2000 caractères.',],
        ];
    }

    #[DataProvider('invalidLinks')]
    public function test_invalid_links_are_refused(mixed $links, string $field, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload($links))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(0, Song::count());
    }

    /**
     * @return array<string, array{0: string, 1: SongLinkKind}>
     */
    public static function addresses(): array
    {
        return [
            'youtube.com'           => ['https://youtube.com/watch?v=a', SongLinkKind::YouTube,],
            'www.youtube.com'       => ['https://www.youtube.com/watch?v=a', SongLinkKind::YouTube,],
            'm.youtube.com'         => ['https://m.youtube.com/watch?v=a', SongLinkKind::YouTube,],
            'youtu.be'              => ['https://youtu.be/a', SongLinkKind::YouTube,],
            'majuscules'            => ['https://WWW.YOUTUBE.COM/watch?v=a', SongLinkKind::YouTube,],
            'faux youtube'          => ['https://notyoutube.com/watch?v=a', SongLinkKind::Other,],
            'youtube dans le chemin' => ['https://example.org/youtube.com', SongLinkKind::Other,],
            'autre site'            => ['https://www.partitions.fr/gloria', SongLinkKind::Other,],
        ];
    }

    #[DataProvider('addresses')]
    public function test_the_type_is_deduced_from_the_address(string $url, SongLinkKind $expected): void
    {
        $this->assertSame($expected, SongLinkKind::fromUrl($url));
    }

    // La fiche montre tous les liens à tout membre ; la liste donne le premier pour « Écouter »
    public function test_members_see_the_links_and_the_list_gives_the_first(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->postJson('/api/songs', $this->payload([['url' => 'https://youtu.be/abc',], ['url' => 'https://example.org/a',],]))
            ->json('data.id');
        Song::create(['title' => 'Kyrie',]);

        $this->actingAsRole(RoleName::Member);
        $this->getJson("/api/songs/{$id}")->assertOk()->assertJsonCount(2, 'data.links');
        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.0.first_link', ['url' => 'https://youtu.be/abc', 'type' => 'youtube',])
            ->assertJsonPath('data.1.first_link', null);
    }

    // Les deux types de liens existent une fois, sous un nom unique (revue de la PR) : plusieurs liens YouTube n'en créent
    // pas d'autre
    public function test_the_link_types_are_unique(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload([['url' => 'https://youtu.be/a',], ['url' => 'https://youtu.be/b',], ['url' => 'https://example.org',],]))
            ->assertCreated();

        $this->assertSame(['Autre', 'YouTube',], LinkType::orderBy('name')->pluck('name')->all());
        $this->expectException(UniqueConstraintViolationException::class);
        LinkType::create(['name' => 'YouTube',]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(mixed $links): array
    {
        return [
            'title'    => 'Gloria',
            'sections' => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            'links'    => $links,
        ];
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }
}
