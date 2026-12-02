<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

// GET /api/masses/{mass}/pptx (KAN-19) : le PPTX de la messe, une diapositive par élément du programme (KAN-5), au gabarit
// de la maquette
class GenerateMassPptxTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
    }

    public function test_one_click_downloads_the_pptx_of_the_mass(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $response = $this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk();

        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.presentationml.presentation');
        $response->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29-1er-dimanche-de-l-avent.pptx');
        $this->assertSame("PK\x03\x04", substr($response->getContent(), 0, 4));
    }

    // Le fichier suit exactement le programme de l'écran « Programme » : mêmes diapositives, dans le même ordre
    public function test_the_slides_follow_the_program_exactly(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $program = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->json('data.slides');

        $slides = $this->slides($this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk());

        $this->assertSame(
            array_map(fn (array $slide) => [mb_strtoupper($slide['label']), ...$slide['lines'],], $program),
            $slides,
        );
        $this->assertSame(['CHANT D\'ENTRÉE · REFRAIN', 'Venez, divin Messie,', 'Sauver nos jours infortunés ;', 'Venez, source de vie,', 'Venez, venez, venez !',], $slides[0]);
        $this->assertSame('KYRIE', $slides[4][0]);
        $this->assertCount(6, $slides);
    }

    // Gabarit de la maquette : 16:9, fond bleu nuit, surtitre doré, paroles en Cormorant Garamond blanc, logo en haut à droite
    public function test_the_slides_use_the_mockup_template(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $files = $this->files($this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk());

        $this->assertStringContainsString('<p:sldSz cx="12192000" cy="6858000"', $files['ppt/presentation.xml']);
        $slide = $files['ppt/slides/slide1.xml'];
        $this->assertStringContainsString('<a:srgbClr val="E7C766"', $slide);
        $this->assertStringContainsString('typeface="Cormorant Garamond"', $slide);
        $this->assertStringContainsString('typeface="Source Sans 3"', $slide);
        $this->assertStringContainsString('sz="5000"', $slide);
        $this->assertStringContainsString('lang="fr-FR"', $slide);
        // Fond bleu nuit et logo sur le masque, dont chaque diapositive hérite
        $master = $files['ppt/slideMasters/slideMaster1.xml'];
        $this->assertStringContainsString('<a:srgbClr val="172B52"', $master);
        $this->assertStringContainsString('<p:pic>', $master);
        $this->assertStringNotContainsString('<p:pic>', $slide);
    }

    // Le logo n'est embarqué qu'une fois, quel que soit le nombre de diapositives (revue de la PR)
    public function test_the_logo_is_embedded_once(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $files = $this->files($this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk());

        $this->assertCount(6, array_filter(array_keys($files), fn (string $name) => preg_match('#^ppt/slides/slide\d+\.xml$#', $name) === 1));
        $this->assertCount(1, array_filter(array_keys($files), fn (string $name) => str_starts_with($name, 'ppt/media/')));
    }

    // Une section trop longue continue sur la diapositive suivante, plus petite, avec le même surtitre
    public function test_a_long_section_continues_on_the_next_slide(): void
    {
        $lyrics = implode("\n", array_map(fn (int $i) => 'Vers '.$i, range(1, 12)));
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->song('Long cantique', [[SectionType::Verse, $lyrics,],]));
        Sanctum::actingAs($this->member);

        $response = $this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk();

        $this->assertSame(
            [
                ['CHANT D\'ENTRÉE', 'Vers 1', 'Vers 2', 'Vers 3', 'Vers 4', 'Vers 5', 'Vers 6',],
                ['CHANT D\'ENTRÉE', 'Vers 7', 'Vers 8', 'Vers 9', 'Vers 10', 'Vers 11', 'Vers 12',],
            ],
            $this->slides($response),
        );
        $this->assertStringContainsString('sz="4000"', $this->files($response)['ppt/slides/slide2.xml']);
    }

    // Une messe sans cantique (ou sans section cochée) ne donne pas un fichier vide
    public function test_a_mass_without_slide_is_refused(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass' => 'Aucun chant à projeter',]);

        $song = $this->song('Rorate caeli', [[SectionType::Chorus, 'Rorate caeli desuper,',],]);
        $this->assignSong($this->mass, 'Offertoire', $song);
        $this->orderSections($this->mass, 'Offertoire', [[$song->sections[0], false,],]);

        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")->assertUnprocessable();
    }

    // Nom du fichier : date puis nom liturgique, l'apostrophe typographique comprise ; la date seule sans nom
    public function test_the_file_name_follows_the_date_and_the_liturgical_name(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        $this->mass->update(['liturgical_name' => 'Noël : messe de l’aurore',]);
        Sanctum::actingAs($this->member);

        $this->get("/api/masses/{$this->mass->uuid}/pptx")
            ->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29-noel-messe-de-l-aurore.pptx');

        $this->mass->update(['liturgical_name' => null,]);

        $this->get("/api/masses/{$this->mass->uuid}/pptx")
            ->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29.pptx');
    }

    // Le fichier temporaire est supprimé une fois lu
    public function test_no_temporary_file_is_left_behind(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->member);
        $before = glob(sys_get_temp_dir().'/kantica-pptx-*') ?: [];

        $this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk();

        $this->assertSame($before, glob(sys_get_temp_dir().'/kantica-pptx-*') ?: []);
    }

    #[DataProvider('roles')]
    public function test_every_role_downloads_the_pptx(RoleName $role): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->userWithRole($role));

        $this->get("/api/masses/{$this->mass->uuid}/pptx")->assertOk();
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

        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/pptx')->assertNotFound();
        $this->getJson('/api/masses/abc/pptx')->assertNotFound();
    }

    // 403 avant tout 404, compte en attente refusé, invité non connecté
    public function test_only_validated_members_download_the_pptx(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")->assertForbidden();
        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/pptx')->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")->assertForbidden();
    }

    public function test_a_guest_cannot_download_the_pptx(): void
    {
        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")->assertUnauthorized();
    }

    // Programme de la maquette : refrain entre les deux premiers couplets, Kyrie d'une seule section, Communion vide
    private function composeMockupMass(): void
    {
        $venez = $this->song('Venez, divin Messie', [
            [SectionType::Chorus, "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !",],
            [SectionType::Verse, "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,",],
            [SectionType::Verse, "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,",],
        ]);
        [$chorus, $verse1, $verse2] = $venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $venez);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$chorus, true,], [$verse1, true,], [$chorus, true,], [$verse2, true,],]);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, "Kyrie eleison.\n\nChriste eleison.",],]));
        $this->assignSong($this->mass, 'Envoi', $this->song('Alma Redemptoris Mater', [[SectionType::Chorus, 'Alma Redemptoris Mater,',],]));
    }

    /**
     * @param  list<array{0: SectionType, 1: string}>  $sections
     */
    private function song(string $title, array $sections): Song
    {
        $song = Song::create(['title' => $title,]);

        foreach ($sections as $position => $section) {
            $song->sections()->create(['type' => $section[0], 'lyrics' => $section[1], 'position' => $position,]);
        }

        return $song->load('sections');
    }

    /**
     * Fichiers du PPTX (archive zip), par nom.
     *
     * @return array<string, string>
     */
    private function files(TestResponse $response): array
    {
        $path = tempnam(sys_get_temp_dir(), 'pptx-test-');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $files = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $files[$zip->getNameIndex($index)] = $zip->getFromIndex($index);
        }

        $zip->close();
        unlink($path);

        return $files;
    }

    /**
     * Texte de chaque diapositive, dans l'ordre : un élément par paragraphe (surtitre, puis chaque ligne des paroles ; une
     * ligne vide donne '').
     *
     * @return list<list<string>>
     */
    private function slides(TestResponse $response): array
    {
        $files = $this->files($response);
        $slides = [];

        for ($index = 1; isset($files["ppt/slides/slide{$index}.xml"]); $index++) {
            $document = new DOMDocument();
            $document->loadXML($files["ppt/slides/slide{$index}.xml"]);
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $paragraphs = [];

            foreach ($xpath->query('//a:p') as $paragraph) {
                $text = '';
                foreach ($xpath->query('.//a:t', $paragraph) as $node) {
                    $text .= $node->textContent;
                }
                $paragraphs[] = trim($text);
            }

            $slides[] = $paragraphs;
        }

        return $slides;
    }
}
