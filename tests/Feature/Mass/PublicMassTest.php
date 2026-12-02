<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/public/masses/{uuid} et /api/public/masses/{uuid}/parts/{part} (KAN-11, par l'UUID de l'adresse depuis KAN-105) :
// programme d'une messe et paroles de ses cantiques, sans connexion, refusés pour un brouillon. GET /api/public/masses/{token}
// (KAN-105) : un ancien lien de partage mène à l'UUID de la messe
class PublicMassTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private Mass $mass;

    private Song $venez;

    private string $uuid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($member);
        // Programme de la maquette : refrain entre les couplets, couplet 3 décoché ; Kyrie ; Offertoire sans section cochée
        $this->venez = $this->song('Venez, divin Messie', 'Abbé Pellegrin', [
            [SectionType::Chorus, "Venez, divin Messie,\nSauver nos jours infortunés ;",],
            [SectionType::Verse, 'Ah ! descendez, hâtez vos pas ;',],
            [SectionType::Verse, 'Ah ! désarmez votre courroux ;',],
            [SectionType::Verse, 'Que nos soupirs soient entendus !',],
        ]);
        [$chorus, $verse1, $verse2, $verse3] = $this->venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venez);
        $this->orderSections($this->mass, 'Chant d\'entrée', [
            [$chorus, true,], [$verse1, true,], [$chorus, true,], [$verse2, true,], [$verse3, false,],
        ]);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', null, [[SectionType::Verse, 'Kyrie eleison.',],]));
        $rorate = $this->song('Rorate caeli', null, [[SectionType::Chorus, 'Rorate caeli desuper,',],]);
        $this->assignSong($this->mass, 'Offertoire', $rorate);
        $this->orderSections($this->mass, 'Offertoire', [[$rorate->sections[0], false,],]);

        Sanctum::actingAs($member);
        $this->putJson("/api/masses/{$this->mass->uuid}/status", ['status' => 'ready',])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->uuid = $this->mass->uuid;
    }

    // Sans connexion : date, heure (KAN-106), nom, temps, cycle, puis les parties chantées avec leurs paroles dans l'ordre de
    // chant (KAN-111 : refrain répété, couplet décoché absent), sans l'Offertoire sans section cochée ni de partie vide. Rien
    // d'autre : ni identifiant de la messe, ni créateur, ni animateur, ni note
    public function test_a_guest_reads_the_public_program(): void
    {
        $response = $this->getJson("/api/public/masses/{$this->uuid}")->assertOk();

        $response->assertExactJson(['data' => [
            'date'              => '2026-11-29',
            'time'              => null,
            'liturgical_name'   => '1er dimanche de l\'Avent',
            'prayer_cycle'      => 'B',
            'liturgical_season' => 'advent',
            'parts'             => [
                [
                    'id'            => $this->part($this->mass, 'Chant d\'entrée')->id,
                    'name'          => 'Chant d\'entrée',
                    'kind'          => 'chant',
                    'title'         => 'Venez, divin Messie',
                    'author'        => 'Abbé Pellegrin',
                    'sections'      => [
                        ['type' => 'refrain', 'number' => null, 'label' => 'Refrain', 'text' => "Venez, divin Messie,\nSauver nos jours infortunés ;",],
                        ['type' => 'couplet', 'number' => 1, 'label' => 'Couplet 1', 'text' => 'Ah ! descendez, hâtez vos pas ;',],
                        ['type' => 'refrain', 'number' => null, 'label' => 'Refrain', 'text' => "Venez, divin Messie,\nSauver nos jours infortunés ;",],
                        ['type' => 'couplet', 'number' => 2, 'label' => 'Couplet 2', 'text' => 'Ah ! désarmez votre courroux ;',],
                    ],
                    'reference'     => null,
                    'reading_title' => null,
                    'text'          => null,
                ],
                [
                    'id'            => $this->part($this->mass, 'Kyrie')->id,
                    'name'          => 'Kyrie',
                    'kind'          => 'chant',
                    'title'         => 'Kyrie XVII',
                    'author'        => null,
                    'sections'      => [['type' => 'couplet', 'number' => 1, 'label' => 'Couplet 1', 'text' => 'Kyrie eleison.',],],
                    'reference'     => null,
                    'reading_title' => null,
                    'text'          => null,
                ],
            ],
        ],]);
    }

    // La messe n'est lue qu'une fois, par son UUID, avec sa composition (revue de la PR de KAN-11) : pas de seconde lecture qui
    // doublerait le coût d'une route publique
    public function test_the_public_program_reads_the_mass_once(): void
    {
        DB::enableQueryLog();

        $this->getJson("/api/public/masses/{$this->uuid}")->assertOk();

        $massReads = array_filter(
            DB::getQueryLog(),
            fn (array $query) => preg_match('/from "masses"/i', $query['query']) === 1,
        );
        DB::disableQueryLog();
        $this->assertCount(1, $massReads);
        $this->assertStringContainsString('"uuid"', array_values($massReads)[0]['query']);
    }

    // Paroles dans l'ordre de chant de la messe : refrain répété, couplet décoché absent, numéros des pastilles
    public function test_the_lyrics_follow_the_mass_order(): void
    {
        $entry = $this->part($this->mass, 'Chant d\'entrée');

        $this->getJson("/api/public/masses/{$this->uuid}/parts/{$entry->id}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'part'     => ['id' => $entry->id, 'name' => 'Chant d\'entrée',],
                'song'     => ['title' => 'Venez, divin Messie', 'author' => 'Abbé Pellegrin',],
                'sections' => [
                    ['type' => 'refrain', 'number' => null, 'label' => 'Refrain', 'text' => "Venez, divin Messie,\nSauver nos jours infortunés ;",],
                    ['type' => 'couplet', 'number' => 1, 'label' => 'Couplet 1', 'text' => 'Ah ! descendez, hâtez vos pas ;',],
                    ['type' => 'refrain', 'number' => null, 'label' => 'Refrain', 'text' => "Venez, divin Messie,\nSauver nos jours infortunés ;",],
                    ['type' => 'couplet', 'number' => 2, 'label' => 'Couplet 2', 'text' => 'Ah ! désarmez votre courroux ;',],
                ],
            ],]);
    }

    // Une partie que le programme public ne montre pas (vide, ou sans section cochée) ou d'une autre messe : 404
    public function test_lyrics_of_a_hidden_or_foreign_part_are_not_found(): void
    {
        $other = $this->createMass($this->userWithRole(RoleName::Member), '2026-12-06');

        $this->getJson("/api/public/masses/{$this->uuid}/parts/{$this->part($this->mass, 'Communion (chant 1)')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->uuid}/parts/{$this->part($this->mass, 'Offertoire')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->uuid}/parts/{$this->part($other, 'Chant d\'entrée')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->uuid}/parts/999")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->uuid}/parts/abc")->assertNotFound();
    }

    // Un brouillon (KAN-110) : 404 avec le code « pas encore publié », sans rien de la messe (ni date, ni nom)
    public function test_a_draft_is_not_published(): void
    {
        $draft = $this->createMass($this->userWithRole(RoleName::Member), '2026-12-06');

        $this->getJson("/api/public/masses/{$draft->uuid}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Ce programme n\'est pas encore publié.', 'code' => 'MASS_NOT_PUBLISHED',]);
    }

    // UUID inconnu ou mal formé : 404, sans le code du brouillon
    public function test_an_unknown_or_malformed_uuid_is_not_found(): void
    {
        $this->getJson('/api/public/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')
            ->assertNotFound()
            ->assertJsonMissingPath('code');
        $this->getJson('/api/public/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/parts/1')->assertNotFound();
        $this->getJson('/api/public/masses/trop-court')->assertNotFound();
        $this->getJson('/api/public/masses/'.$this->uuid.'0')->assertNotFound();
        $this->getJson("/api/public/masses/{$this->mass->id}")->assertNotFound();
    }

    // L'UUID en majuscules désigne la même messe (adresse recopiée à la main)
    public function test_an_uppercase_uuid_reads_the_same_program(): void
    {
        $this->getJson('/api/public/masses/'.strtoupper($this->uuid))
            ->assertOk()
            ->assertJsonPath('data.liturgical_name', '1er dimanche de l\'Avent');
    }

    // Programme repassé en brouillon (KAN-110) : plus rien de lisible, paroles comprises
    public function test_a_program_back_to_draft_is_not_published(): void
    {
        $this->mass->refresh()->forceFill(['status' => 'draft',])->save();

        $this->getJson("/api/public/masses/{$this->uuid}")->assertNotFound()->assertJsonPath('code', 'MASS_NOT_PUBLISHED');
        $this->getJson("/api/public/masses/{$this->uuid}/parts/{$this->part($this->mass, 'Chant d\'entrée')->id}")
            ->assertNotFound()
            ->assertJsonPath('code', 'MASS_NOT_PUBLISHED');
    }

    // Un ancien lien de partage (KAN-11) donne l'UUID d'un programme prêt ou terminé, et rien d'autre. Le lien d'un brouillon
    // ne mène nulle part, comme depuis KAN-110 : 404, sans son UUID (revue de la PR)
    public function test_an_old_share_link_leads_to_the_mass_address(): void
    {
        $this->mass->refresh()->forceFill(['share_token' => str_repeat('a', 32),])->save();
        $draft = $this->createMass($this->userWithRole(RoleName::Member), '2026-12-06');
        $draft->forceFill(['share_token' => str_repeat('b', 32),])->save();

        $this->getJson('/api/public/masses/'.str_repeat('a', 32))->assertOk()->assertExactJson(['data' => ['uuid' => $this->uuid,],]);
        $this->getJson('/api/public/masses/'.str_repeat('b', 32))
            ->assertNotFound()
            ->assertDontSee($draft->uuid);
        $this->getJson('/api/public/masses/'.str_repeat('c', 32))->assertNotFound();
        $this->getJson('/api/public/masses/'.str_repeat('d', 33))->assertNotFound();
    }

    // Un compte connecté (même sans rôle) lit aussi le programme public : la route n'exige rien
    public function test_a_connected_account_also_reads_the_public_program(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/public/masses/{$this->uuid}")->assertOk();
    }

    // Lecture publique limitée à 60 appels par minute et par adresse
    public function test_public_reads_are_rate_limited(): void
    {
        $this->getJson("/api/public/masses/{$this->uuid}")
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '60');

        for ($i = 0; $i < 59; $i++) {
            $this->getJson("/api/public/masses/{$this->uuid}");
        }

        $this->getJson("/api/public/masses/{$this->uuid}")->assertTooManyRequests();
    }

    /**
     * @param  list<array{0: SectionType, 1: string}>  $sections
     */
    private function song(string $title, ?string $author, array $sections): Song
    {
        $song = Song::create(['title' => $title, 'author' => $author,]);

        foreach ($sections as $position => $section) {
            $song->sections()->create(['type' => $section[0], 'lyrics' => $section[1], 'position' => $position,]);
        }

        return $song->load('sections');
    }
}
