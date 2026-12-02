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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET /api/masses/{mass}/program (KAN-5) : parties numérotées dans l'ordre liturgique, puis diapositives du PPTX (KAN-19)
// dans l'ordre de projection
class MassProgramTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string CHORUS = "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !";

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
    }

    // Maquette du programme : refrain entre les couplets, couplet 3 décoché, Kyrie d'une seule section, Communion vide
    public function test_the_program_lists_the_parts_and_the_slides_in_order(): void
    {
        $venez = $this->song('Venez, divin Messie', [
            [SectionType::Chorus, self::CHORUS,],
            [SectionType::Verse, "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,",],
            [SectionType::Verse, "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,",],
            [SectionType::Verse, 'Que nos soupirs soient entendus !',],
        ]);
        [$chorus, $verse1, $verse2, $verse3] = $venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $venez);
        $this->orderSections($this->mass, 'Chant d\'entrée', [
            [$chorus, true,], [$verse1, true,], [$chorus, true,], [$verse2, true,], [$verse3, false,],
        ]);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, "Kyrie eleison.\nChriste eleison.",],]));
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();

        $response->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.date', '2026-11-29')
            ->assertJsonPath('data.liturgical_name', '1er dimanche de l\'Avent')
            ->assertJsonPath('data.prayer_cycle', 'B')
            ->assertJsonPath('data.liturgical_season', 'advent');
        $this->assertSame(
            // Tous les éléments, dans leur ordre (KAN-112) : sans diapositive, la raison
            [
                [1, 'Chant d\'entrée', 'Venez, divin Messie', 'R · C1 · R · C2', 4, null,],
                [2, 'Kyrie', 'Kyrie XVII', 'Texte complet', 1, null,],
                ...array_map(
                    fn (int $index) => [$index + 1, self::STRUCTURE_LABELS[$index], null, null, 0, $this->emptyReason(self::STRUCTURE_LABELS[$index]),],
                    range(2, count(self::STRUCTURE_LABELS) - 1),
                ),
            ],
            array_map(fn (array $part) => [
                $part['number'], $part['name'], $part['song']['title'] ?? null, $part['summary'], $part['slides_count'], $part['skip_reason'],
            ], $response->json('data.parts')),
        );
        $this->assertSame($this->part($this->mass, 'Chant d\'entrée')->id, $response->json('data.parts.0.id'));
        $this->assertSame($venez->id, $response->json('data.parts.0.song.id'));

        $this->assertSame(
            [
                ['Chant d\'entrée · Refrain', explode("\n", self::CHORUS), 50,],
                ['Chant d\'entrée · Couplet 1', ['Ah ! descendez, hâtez vos pas ;', 'Sauvez les hommes du trépas,',], 50,],
                ['Chant d\'entrée · Refrain', explode("\n", self::CHORUS), 50,],
                ['Chant d\'entrée · Couplet 2', ['Ah ! désarmez votre courroux ;', 'Nous soupirons à vos genoux,',], 50,],
                ['Kyrie', ['Kyrie eleison.', 'Christe eleison.',], 50,],
            ],
            array_map(fn (array $slide) => [$slide['label'], $slide['lines'], $slide['font_size'],], $response->json('data.slides')),
        );
        $this->assertSame(
            array_fill(0, 4, $this->part($this->mass, 'Chant d\'entrée')->id),
            array_slice(array_column($response->json('data.slides'), 'part_id'), 0, 4),
        );
    }

    // Une partie dont aucune section n'est cochée est listée avec son cantique, sans diapositive
    public function test_a_song_without_checked_section_gives_no_slide(): void
    {
        $song = $this->song('Rorate caeli', [[SectionType::Chorus, 'Rorate caeli desuper,',], [SectionType::Verse, 'Ne irascaris Domine,',],]);
        $this->assignSong($this->mass, 'Offertoire', $song);
        $this->orderSections($this->mass, 'Offertoire', [[$song->sections[0], false,], [$song->sections[1], false,],]);
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->assertJsonPath('data.slides', []);

        $offertory = $this->programPart($response->json('data.parts'), 'Offertoire');
        $this->assertSame('Rorate caeli', $offertory['song']['title']);
        $this->assertSame('', $offertory['summary']);
        $this->assertSame(0, $offertory['slides_count']);
        $this->assertSame('no_section', $offertory['skip_reason']);
    }

    // Libellés de la fiche (KAN-97) : numéro saisi puis la suite, et une strophe « autre » sous son libellé
    public function test_section_labels_follow_the_song_sheet(): void
    {
        $song = $this->song('Alma Redemptoris Mater', [
            [SectionType::Verse, 'Alma Redemptoris Mater,', 3,],
            [SectionType::Other, 'Ave, Regina caelorum,', null, 'Pont',],
            [SectionType::Verse, 'Tu quae genuisti,',],
        ]);
        $this->assignSong($this->mass, 'Envoi', $song);
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();

        $this->assertSame(['Envoi · Couplet 3', 'Envoi · Pont', 'Envoi · Couplet 4',], array_column($response->json('data.slides'), 'label'));
        $this->assertSame('C3 · Pont · C4', $this->programPart($response->json('data.parts'), 'Envoi')['summary']);
    }

    // Plusieurs refrains : « Refrain 1 », « Refrain 2 » sur les diapositives, « R1 », « R2 » dans le résumé (KAN-97)
    public function test_several_choruses_are_numbered_on_the_slides(): void
    {
        $song = $this->song('Litanies', [
            [SectionType::Chorus, 'Kyrie eleison',],
            [SectionType::Verse, 'Christe audi nos',],
            [SectionType::Chorus, 'Christe eleison',],
        ]);
        $this->assignSong($this->mass, 'Envoi', $song);
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();

        $this->assertSame(['Envoi · Refrain 1', 'Envoi · Couplet 1', 'Envoi · Refrain 2',], array_column($response->json('data.slides'), 'label'));
        $this->assertSame('R1 · C1 · R2', $this->programPart($response->json('data.parts'), 'Envoi')['summary']);
    }

    // Section trop longue : réduite puis continuée sur une autre diapositive, avec le même surtitre et la même taille
    public function test_a_long_section_continues_on_another_slide(): void
    {
        $lyrics = implode("\n", array_map(fn (int $i) => 'Vers '.$i, range(1, 10)));
        $this->assignSong($this->mass, 'Communion (chant 1)', $this->song('Long cantique', [[SectionType::Verse, $lyrics,], [SectionType::Chorus, 'Alléluia !',],]));
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();

        $this->assertSame(
            [
                ['Communion (chant 1) · Couplet 1', ['Vers 1', 'Vers 2', 'Vers 3', 'Vers 4', 'Vers 5',], 44,],
                ['Communion (chant 1) · Couplet 1', ['Vers 6', 'Vers 7', 'Vers 8', 'Vers 9', 'Vers 10',], 44,],
                ['Communion (chant 1) · Refrain', ['Alléluia !',], 50,],
            ],
            array_map(fn (array $slide) => [$slide['label'], $slide['lines'], $slide['font_size'],], $response->json('data.slides')),
        );
        $this->assertSame(3, $this->programPart($response->json('data.parts'), 'Communion (chant 1)')['slides_count']);
    }

    // Messe vide : les éléments chantés ignorés, aucune diapositive
    public function test_an_empty_mass_has_no_slide(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->assertJsonPath('data.slides', []);

        $this->assertSame(array_fill(0, 21, 0), array_column($response->json('data.parts'), 'slides_count'));
        $this->assertSame(range(1, 21), array_column($response->json('data.parts'), 'number'));
    }

    // Lecture seule : le programme n'écrit rien
    public function test_reading_the_program_writes_nothing(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->member);
        DB::enableQueryLog();

        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();

        $writes = array_filter(
            DB::getQueryLog(),
            fn (array $query) => preg_match('/^\s*(insert|update|delete)/i', $query['query']) === 1,
        );
        DB::disableQueryLog();
        $this->assertSame([], array_values($writes));
    }

    // Le nombre de requêtes ne dépend pas du nombre de cantiques
    public function test_the_program_runs_the_same_queries_whatever_the_number_of_songs(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->member);
        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();
        $few = $this->countQueries(fn () => $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk());

        foreach (['Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion (chant 1)', 'Envoi',] as $name) {
            $this->assignSong($this->mass, $name, $this->venezDivinMessie());
        }
        $many = $this->countQueries(fn () => $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk());

        $this->assertSame($few, $many);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_program(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->assertJsonCount(21, 'data.parts');
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function roles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/program')->assertNotFound();
        $this->getJson('/api/masses/abc/program')->assertNotFound();
        $this->getJson('/api/masses/9999999999999999999/program')->assertNotFound();
    }

    // Le rôle est contrôlé sur la route, avec la classe : 403 avant tout 404
    public function test_an_account_without_role_cannot_read_the_program(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertForbidden();
        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/program')->assertForbidden();
    }

    public function test_a_pending_member_cannot_read_the_program(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertForbidden();
    }

    public function test_a_guest_cannot_read_the_program(): void
    {
        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertUnauthorized();
    }

    /**
     * @param  list<array{0: SectionType, 1: string, 2?: int|null, 3?: string}>  $sections  [type, paroles, numéro saisi, libellé]
     */
    private function song(string $title, array $sections): Song
    {
        $song = Song::create(['title' => $title,]);

        foreach ($sections as $position => $section) {
            $song->sections()->create([
                'type'     => $section[0],
                'lyrics'   => $section[1],
                'number'   => $section[2] ?? null,
                'label'    => $section[3] ?? null,
                'position' => $position,
            ]);
        }

        return $song->load('sections');
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    private function programPart(array $parts, string $name): array
    {
        return collect($parts)->firstWhere('name', $name);
    }

    // Raison donnée pour un élément vide de la structure de départ (KAN-112)
    private function emptyReason(string $label): string
    {
        return match ($label) {
            '1re lecture', '2e lecture', 'Évangile' => 'reading',
            'Psaume'                                => 'no_refrain',
            'Prière universelle'                    => 'not_projected',
            default                                 => 'no_song',
        };
    }
}
