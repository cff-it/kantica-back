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

// GET /api/public/masses/{token} et /api/public/masses/{token}/parts/{part} (KAN-11) : programme d'une messe publique et
// paroles de ses cantiques, sans connexion, par le jeton du lien de partage
class PublicMassTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private Mass $mass;

    private Song $venez;

    private string $token;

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
        $this->assignSong($this->mass, 'Entrée', $this->venez);
        $this->orderSections($this->mass, 'Entrée', [
            [$chorus, true,], [$verse1, true,], [$chorus, true,], [$verse2, true,], [$verse3, false,],
        ]);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', null, [[SectionType::Verse, 'Kyrie eleison.',],]));
        $rorate = $this->song('Rorate caeli', null, [[SectionType::Chorus, 'Rorate caeli desuper,',],]);
        $this->assignSong($this->mass, 'Offertoire', $rorate);
        $this->orderSections($this->mass, 'Offertoire', [[$rorate->sections[0], false,],]);

        Sanctum::actingAs($member);
        $this->token = $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->json('data.share_token');
        $this->app['auth']->forgetGuards();
    }

    // Sans connexion : date, nom, temps, cycle, puis les parties chantées seulement (pas d'Offertoire sans section cochée, ni de
    // partie vide), dans l'ordre
    public function test_a_guest_reads_the_public_program(): void
    {
        $response = $this->getJson("/api/public/masses/{$this->token}")->assertOk();

        $response->assertExactJson(['data' => [
            'date'              => '2026-11-29',
            'liturgical_name'   => '1er dimanche de l\'Avent',
            'prayer_cycle'      => 'B',
            'liturgical_season' => 'advent',
            'parts'             => [
                ['id' => $this->part($this->mass, 'Entrée')->id, 'name' => 'Entrée', 'title' => 'Venez, divin Messie',],
                ['id' => $this->part($this->mass, 'Kyrie')->id, 'name' => 'Kyrie', 'title' => 'Kyrie XVII',],
            ],
        ],]);
    }

    // La messe n'est lue qu'une fois, par son jeton, avec sa composition (revue de la PR) : pas de seconde lecture qui
    // doublerait le coût d'une route publique et pourrait renvoyer une messe dépubliée entre-temps
    public function test_the_public_program_reads_the_mass_once(): void
    {
        DB::enableQueryLog();

        $this->getJson("/api/public/masses/{$this->token}")->assertOk();

        $massReads = array_filter(
            DB::getQueryLog(),
            fn (array $query) => preg_match('/from "masses"/i', $query['query']) === 1,
        );
        DB::disableQueryLog();
        $this->assertCount(1, $massReads);
        $this->assertStringContainsString('"status"', array_values($massReads)[0]['query']);
    }

    // Paroles dans l'ordre de chant de la messe : refrain répété, couplet décoché absent, numéros des pastilles
    public function test_the_lyrics_follow_the_mass_order(): void
    {
        $entry = $this->part($this->mass, 'Entrée');

        $this->getJson("/api/public/masses/{$this->token}/parts/{$entry->id}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'part'     => ['id' => $entry->id, 'name' => 'Entrée',],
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

        $this->getJson("/api/public/masses/{$this->token}/parts/{$this->part($this->mass, 'Communion')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->token}/parts/{$this->part($this->mass, 'Offertoire')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->token}/parts/{$this->part($other, 'Entrée')->id}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->token}/parts/999")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->token}/parts/abc")->assertNotFound();
    }

    // Un brouillon (KAN-110), un jeton inconnu ou mal formé donnent le même 404, sans dire si la messe existe
    public function test_a_draft_or_an_unknown_token_is_not_found(): void
    {
        $private = $this->createMass($this->userWithRole(RoleName::Member), '2026-12-06');
        $private->forceFill(['share_token' => str_repeat('b', 32),])->save();

        $this->getJson('/api/public/masses/'.str_repeat('b', 32))->assertNotFound();
        $this->getJson('/api/public/masses/'.str_repeat('c', 32))->assertNotFound();
        $this->getJson('/api/public/masses/trop-court')->assertNotFound();
        $this->getJson('/api/public/masses/'.str_repeat('d', 33))->assertNotFound();
        $this->getJson("/api/public/masses/{$private->id}")->assertNotFound();
    }

    // Programme repassé en brouillon (KAN-110) : le lien ne mène plus nulle part, paroles comprises
    public function test_a_program_back_to_draft_is_not_found(): void
    {
        $this->mass->refresh()->forceFill(['status' => 'draft',])->save();

        $this->getJson("/api/public/masses/{$this->token}")->assertNotFound();
        $this->getJson("/api/public/masses/{$this->token}/parts/{$this->part($this->mass, 'Entrée')->id}")->assertNotFound();
    }

    // Un compte connecté (même sans rôle) lit aussi le programme public : la route n'exige rien
    public function test_a_connected_account_also_reads_the_public_program(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/public/masses/{$this->token}")->assertOk();
    }

    // Lecture publique limitée à 60 appels par minute et par adresse
    public function test_public_reads_are_rate_limited(): void
    {
        $this->getJson("/api/public/masses/{$this->token}")
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '60');

        for ($i = 0; $i < 59; $i++) {
            $this->getJson("/api/public/masses/{$this->token}");
        }

        $this->getJson("/api/public/masses/{$this->token}")->assertTooManyRequests();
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
