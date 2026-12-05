<?php

namespace Tests\Feature\Mass;

use App\Enums\MassSlideOrigin;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassSlide;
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

// GET /api/masses/{mass}/pptx (KAN-19, KAN-128) : le PPTX de la messe, fait de ses diapositives enregistrées (KAN-124), qui
// sont générées au premier fichier ; polices incluses
class GenerateMassPptxTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string NS_DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const string NS_PRESENTATION = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    // Un pixel de la diapositive vaut 9525 EMU, l'unité des positions d'un PPTX
    private const int EMU = 9525;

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

        $response = $this->get($this->url())->assertOk();

        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.presentationml.presentation');
        $response->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29-1er-dimanche-de-l-avent.pptx');
        $this->assertSame("PK\x03\x04", substr($response->getContent(), 0, 4));
    }

    // Sans diapositive enregistrée, le premier fichier les génère d'après le programme de l'écran « Programme » et les
    // enregistre : mêmes diapositives, dans le même ordre, que l'écran des diapositives retrouvera
    public function test_the_first_pptx_saves_the_slides_of_the_program(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $program = $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->json('data.slides');
        $this->assertSame(0, MassSlide::query()->count());

        $slides = $this->slides($this->get($this->url())->assertOk());

        $this->assertSame(
            array_map(fn (array $slide) => [mb_strtoupper($slide['label']), ...$slide['lines'],], $program),
            $slides,
        );
        $this->assertSame(['CHANT D\'ENTRÉE · REFRAIN', 'Venez, divin Messie,', 'Sauver nos jours infortunés ;', 'Venez, source de vie,', 'Venez, venez, venez !',], $slides[0]);
        $this->assertSame('KYRIE', $slides[4][0]);
        $this->assertCount(6, $slides);
        $saved = MassSlide::query()->where('mass_id', $this->mass->id)->orderBy('position')->get();
        $this->assertCount(6, $saved);
        $this->assertSame(
            $saved->map(fn (MassSlide $slide) => mb_strtoupper($slide->objects[0]['text']))->all(),
            array_column($slides, 0),
        );

        // Un second fichier relit les mêmes diapositives, sans en créer d'autres
        $this->assertSame($slides, $this->slides($this->get($this->url())->assertOk()));
        $this->assertSame($saved->pluck('uuid')->all(), MassSlide::query()->orderBy('position')->pluck('uuid')->all());
    }

    // Gabarit des diapositives générées : 16:9, fond bleu nuit, surtitre doré, paroles en Cormorant Garamond blanc, logo en
    // haut à droite ; zones aux positions de l'écran, décalées pour que les lignes tombent à la même hauteur
    public function test_the_slides_use_the_mockup_template(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $files = $this->files($this->get($this->url())->assertOk());

        $this->assertStringContainsString('<p:sldSz cx="12192000" cy="6858000"', $files['ppt/presentation.xml']);
        $slide = $files['ppt/slides/slide1.xml'];
        $this->assertStringContainsString('<a:srgbClr val="E7C766"', $slide);
        $this->assertStringContainsString('typeface="Cormorant Garamond"', $slide);
        $this->assertStringContainsString('typeface="Source Sans 3"', $slide);
        $this->assertStringContainsString('sz="5000"', $slide);
        $this->assertStringContainsString('lang="fr-FR"', $slide);
        // Surtitre à 154 px du haut à l'écran, 158 dans le PPTX ; paroles à 215 px, 211 dans le PPTX ; interligne de 66,75 pt
        // arrondi à 67 ; lettres du surtitre espacées de 2 pt
        $shapes = $this->shapes($slide);
        $this->assertSame([90 * self::EMU, 158 * self::EMU, 1100 * self::EMU, 50 * self::EMU,], $shapes[0]['frame']);
        $this->assertSame([90 * self::EMU, 211 * self::EMU, 1100 * self::EMU, 465 * self::EMU,], $shapes[1]['frame']);
        $this->assertSame(['2000',], array_unique($shapes[0]['lineSpacing']));
        $this->assertSame(['6700',], array_unique($shapes[1]['lineSpacing']));
        $this->assertStringContainsString('spc="200"', $slide);
        // Fond bleu nuit et logo sur le masque, dont chaque diapositive hérite
        $master = $files['ppt/slideMasters/slideMaster1.xml'];
        $this->assertStringContainsString('<a:srgbClr val="172B52"', $master);
        $this->assertStringContainsString('<p:pic>', $master);
        $this->assertStringNotContainsString('<p:pic>', $slide);
    }

    // Le logo n'est embarqué qu'une fois, quel que soit le nombre de diapositives (revue de la PR de KAN-19)
    public function test_the_logo_is_embedded_once(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $files = $this->files($this->get($this->url())->assertOk());

        $this->assertCount(6, array_filter(array_keys($files), fn (string $name) => preg_match('#^ppt/slides/slide\d+\.xml$#', $name) === 1));
        $this->assertCount(1, array_filter(array_keys($files), fn (string $name) => str_starts_with($name, 'ppt/media/')));
    }

    // Une section trop longue continue sur la diapositive suivante, plus petite, avec le même surtitre
    public function test_a_long_section_continues_on_the_next_slide(): void
    {
        $lyrics = implode("\n", array_map(fn (int $i) => 'Vers '.$i, range(1, 12)));
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->song('Long cantique', [[SectionType::Verse, $lyrics,],]));
        Sanctum::actingAs($this->member);

        $response = $this->get($this->url())->assertOk();

        $this->assertSame(
            [
                ['CHANT D\'ENTRÉE', 'Vers 1', 'Vers 2', 'Vers 3', 'Vers 4', 'Vers 5', 'Vers 6',],
                ['CHANT D\'ENTRÉE', 'Vers 7', 'Vers 8', 'Vers 9', 'Vers 10', 'Vers 11', 'Vers 12',],
            ],
            $this->slides($response),
        );
        $this->assertStringContainsString('sz="4000"', $this->files($response)['ppt/slides/slide2.xml']);
    }

    // Une diapositive retouchée part telle qu'enregistrée : texte et retours à la ligne, position, taille, police, taille de
    // police, gras, italique, couleur, alignement, espacement des lettres, interligne
    public function test_a_retouched_slide_is_exported_as_saved(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $this->getJson("/api/masses/{$this->mass->uuid}/slides")->assertOk();
        $slide = MassSlide::query()->where('mass_id', $this->mass->id)->where('position', 2)->firstOrFail();
        $objects = $slide->objects;
        $objects[1] = [
            ...$objects[1],
            'x'              => 120,
            'y'              => 300,
            'width'          => 1000,
            'height'         => 300,
            'text'           => "Ah ! descendez,\n\nhâtez vos pas",
            'font'           => 'Source Sans 3',
            'size'           => 44,
            'bold'           => true,
            'italic'         => true,
            'color'          => '#ff6600',
            'align'          => 'center',
            'letter_spacing' => 1.5,
            'line_height'    => 1.2,
        ];
        $slide->update(['objects' => $objects, 'retouched' => true,]);

        $response = $this->get($this->url())->assertOk();

        $this->assertSame(['CHANT D\'ENTRÉE · COUPLET 1', 'Ah ! descendez,', '', 'hâtez vos pas',], $this->slides($response)[1]);
        $lyrics = $this->shapes($this->files($response)['ppt/slides/slide2.xml'])[1];
        // 300 px à l'écran ; 302 dans le PPTX : Source Sans 3 de 44 pt (hauteurs de l'écran, 1024 et 400 sur 1000 ; descente du
        // fichier inclus, 326), interligne de 52,8 pt arrondi à 53
        $this->assertSame([120 * self::EMU, 302 * self::EMU, 1000 * self::EMU, 300 * self::EMU,], $lyrics['frame']);
        $this->assertSame(['5300',], array_unique($lyrics['lineSpacing']));
        $this->assertSame(['ctr',], array_unique($lyrics['align']));
        $this->assertSame(
            ['typeface' => 'Source Sans 3', 'sz' => '4400', 'b' => '1', 'i' => '1', 'spc' => '150', 'color' => 'FF6600',],
            $lyrics['runs'][0],
        );
    }

    // Ordre des diapositives enregistrées (une diapositive ajoutée reste derrière celle qu'elle suit), objets dans l'ordre
    // d'empilement (le premier dessous), diapositive supprimée laissée de côté
    public function test_the_pptx_follows_the_order_and_the_stacking_of_the_saved_slides(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $uuids = array_column($this->getJson("/api/masses/{$this->mass->uuid}/slides")->assertOk()->json('data'), 'uuid');
        $added = MassSlide::create([
            'mass_id'  => $this->mass->id,
            'position' => 0,
            'origin'   => MassSlideOrigin::Added,
            'objects'  => [$this->textObject('below', 'Dessous', 100), $this->textObject('above', 'Dessus', 120),],
        ]);
        array_splice($uuids, 1, 0, [$added->uuid,]);

        foreach ($uuids as $index => $uuid) {
            MassSlide::query()->where('uuid', $uuid)->update(['position' => $index + 1,]);
        }

        MassSlide::query()->where('uuid', $uuids[4])->firstOrFail()->delete();

        $response = $this->get($this->url())->assertOk();

        $this->assertSame(
            ['CHANT D\'ENTRÉE · REFRAIN', 'Dessous', 'CHANT D\'ENTRÉE · COUPLET 1', 'CHANT D\'ENTRÉE · REFRAIN', 'KYRIE', 'ENVOI',],
            array_column($this->slides($response), 0),
        );
        $this->assertSame(
            ['Dessous', 'Dessus',],
            array_map(fn (array $shape) => $shape['text'], $this->shapes($this->files($response)['ppt/slides/slide2.xml'])),
        );
    }

    // Une messe sans chant (ou sans strophe cochée) ne donne pas un fichier vide
    public function test_a_mass_without_slide_is_refused(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson($this->url())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass' => 'Rien à projeter : choisissez un chant',]);

        $song = $this->song('Rorate caeli', [[SectionType::Chorus, 'Rorate caeli desuper,',],]);
        $this->assignSong($this->mass, 'Offertoire', $song);
        $this->orderSections($this->mass, 'Offertoire', [[$song->sections[0], false,],]);

        $this->getJson($this->url())->assertUnprocessable();
        $this->assertSame(0, MassSlide::query()->count());
    }

    // Toutes les diapositives supprimées : le 422 dit comment les refaire
    public function test_a_mass_whose_slides_were_all_deleted_is_refused_with_its_reason(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $this->get($this->url())->assertOk();
        MassSlide::query()->get()->each(fn (MassSlide $slide) => $slide->delete());

        $this->getJson($this->url())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass' => 'Rien à projeter : toutes les diapositives ont été supprimées. Pour les refaire d\'après la messe, choisissez « Réinitialiser les diapositives » dans l\'écran « Diapositives ».',]);
    }

    // Polices incluses au format de PowerPoint : un fichier EOT par style employé (Source Sans 3 gras pour les surtitres,
    // Cormorant Garamond pour les paroles), déclaré dans la présentation
    public function test_the_fonts_in_use_are_embedded(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);

        $files = $this->files($this->get($this->url())->assertOk());

        $this->assertSame(
            [
                'Source Sans 3'      => ['bold' => 'SourceSans3-Bold.ttf',],
                'Cormorant Garamond' => ['regular' => 'CormorantGaramond-Regular.ttf',],
            ],
            $this->embeddedFonts($files),
        );
        $this->assertStringContainsString('embedTrueTypeFonts="1"', $files['ppt/presentation.xml']);
        $this->assertStringContainsString('<Default Extension="fntdata" ContentType="application/x-fontdata"/>', $files['[Content_Types].xml']);
        $this->assertCount(2, array_filter(array_keys($files), fn (string $name) => str_starts_with($name, 'ppt/fonts/')));
    }

    // Seuls les styles employés partent dans le fichier : une retouche en gras italique ajoute ce style
    public function test_only_the_styles_in_use_are_embedded(): void
    {
        $this->composeMockupMass();
        Sanctum::actingAs($this->member);
        $this->getJson("/api/masses/{$this->mass->uuid}/slides")->assertOk();
        $slide = MassSlide::query()->where('mass_id', $this->mass->id)->where('position', 1)->firstOrFail();
        $objects = $slide->objects;
        $objects[1] = [...$objects[1], 'bold' => true, 'italic' => true,];
        $slide->update(['objects' => $objects, 'retouched' => true,]);

        $files = $this->files($this->get($this->url())->assertOk());

        $this->assertSame(
            [
                'Source Sans 3'      => ['bold' => 'SourceSans3-Bold.ttf',],
                'Cormorant Garamond' => ['regular' => 'CormorantGaramond-Regular.ttf', 'boldItalic' => 'CormorantGaramond-BoldItalic.ttf',],
            ],
            $this->embeddedFonts($files),
        );
    }

    // Nom du fichier : date puis nom liturgique, l'apostrophe typographique comprise ; la date seule sans nom
    public function test_the_file_name_follows_the_date_and_the_liturgical_name(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        $this->mass->update(['liturgical_name' => 'Noël : messe de l’aurore',]);
        Sanctum::actingAs($this->member);

        $this->get($this->url())
            ->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29-noel-messe-de-l-aurore.pptx');

        $this->mass->update(['liturgical_name' => null,]);

        $this->get($this->url())
            ->assertHeader('Content-Disposition', 'attachment; filename=2026-11-29.pptx');
    }

    // Le fichier temporaire est supprimé une fois lu
    public function test_no_temporary_file_is_left_behind(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->member);
        $before = glob(sys_get_temp_dir().'/kantica-pptx-*') ?: [];

        $this->get($this->url())->assertOk();

        $this->assertSame($before, glob(sys_get_temp_dir().'/kantica-pptx-*') ?: []);
    }

    // Tout membre validé télécharge le PPTX, même sans le droit « modifier les messes » qui ouvre l'écran des diapositives :
    // le fichier enregistre alors les diapositives générées, comme l'écran l'aurait fait
    #[DataProvider('roles')]
    public function test_every_role_downloads_the_pptx(RoleName $role): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());
        Sanctum::actingAs($this->userWithRole($role));

        $this->get($this->url())->assertOk();
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function roles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Bureau,],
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
        $this->getJson($this->url())->assertForbidden();
        $this->getJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/pptx')->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_a_guest_cannot_download_the_pptx(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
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
     * Zone de texte d'une diapositive ajoutée à la main (KAN-126), au style des paroles
     *
     * @return array<string, mixed>
     */
    private function textObject(string $id, string $text, int $y): array
    {
        return [
            'id'             => $id,
            'type'           => 'text',
            'x'              => 90,
            'y'              => $y,
            'width'          => 1100,
            'height'         => 100,
            'text'           => $text,
            'font'           => 'Cormorant Garamond',
            'size'           => 50,
            'bold'           => false,
            'italic'         => false,
            'color'          => '#ffffff',
            'align'          => 'left',
            'uppercase'      => false,
            'letter_spacing' => 0,
            'line_height'    => 1.335,
        ];
    }

    private function url(): string
    {
        return "/api/masses/{$this->mass->uuid}/pptx";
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
            $xpath = $this->xpath($files["ppt/slides/slide{$index}.xml"]);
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

    /**
     * Zones de texte d'une diapositive, dans l'ordre d'empilement : cadre en EMU (x, y, largeur, hauteur), interligne et
     * alignement de chaque paragraphe, style de chaque passage, texte
     *
     * @return list<array{frame: list<int>, lineSpacing: list<string>, align: list<string>, runs: list<array<string, string>>, text: string}>
     */
    private function shapes(string $xml): array
    {
        $xpath = $this->xpath($xml);
        $shapes = [];

        foreach ($xpath->query('//p:sp') as $shape) {
            $offset = $xpath->query('.//a:xfrm/a:off', $shape)->item(0);
            $extent = $xpath->query('.//a:xfrm/a:ext', $shape)->item(0);
            $runs = [];

            foreach ($xpath->query('.//a:r/a:rPr', $shape) as $properties) {
                $runs[] = [
                    'typeface' => $xpath->query('a:latin', $properties)->item(0)->getAttribute('typeface'),
                    'sz'       => $properties->getAttribute('sz'),
                    'b'        => $properties->getAttribute('b'),
                    'i'        => $properties->getAttribute('i'),
                    'spc'      => $properties->getAttribute('spc'),
                    'color'    => $xpath->query('a:solidFill/a:srgbClr', $properties)->item(0)->getAttribute('val'),
                ];
            }

            $shapes[] = [
                'frame'       => array_map('intval', [
                    $offset->getAttribute('x'), $offset->getAttribute('y'), $extent->getAttribute('cx'), $extent->getAttribute('cy'),
                ]),
                'lineSpacing' => array_map(fn ($node) => $node->getAttribute('val'), iterator_to_array($xpath->query('.//a:lnSpc/a:spcPts', $shape))),
                'align'       => array_map(fn ($node) => $node->getAttribute('algn'), iterator_to_array($xpath->query('.//a:pPr', $shape))),
                'runs'        => $runs,
                'text'        => trim(implode("\n", array_map(fn ($node) => $node->textContent, iterator_to_array($xpath->query('.//a:t', $shape))))),
            ];
        }

        return $shapes;
    }

    /**
     * Polices déclarées dans la présentation (`p:embeddedFontLst`) : par famille, le fichier TTF de `resources/fonts` que
     * contient le fichier EOT de chaque style (sa fin), après contrôle de l'en-tête
     *
     * @param  array<string, string>  $files
     * @return array<string, array<string, string>>
     */
    private function embeddedFonts(array $files): array
    {
        $relationships = $this->xpath($files['ppt/_rels/presentation.xml.rels']);
        $relationships->registerNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');
        $targets = [];

        foreach ($relationships->query('//rel:Relationship') as $relationship) {
            $targets[$relationship->getAttribute('Id')] = $relationship->getAttribute('Target');
        }

        $ttf = [];

        foreach (glob(resource_path('fonts/*.ttf')) as $file) {
            $ttf[basename($file)] = file_get_contents($file);
        }

        $presentation = $this->xpath($files['ppt/presentation.xml']);
        $fonts = [];

        foreach ($presentation->query('//p:embeddedFontLst/p:embeddedFont') as $embedded) {
            $typeface = $presentation->query('p:font', $embedded)->item(0)->getAttribute('typeface');

            foreach ($presentation->query('p:regular|p:bold|p:italic|p:boldItalic', $embedded) as $style) {
                $target = $targets[$style->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')];
                $this->assertSame('http://schemas.openxmlformats.org/officeDocument/2006/relationships/font', $this->relationshipType($relationships, $target));
                $eot = $files['ppt/'.$target];
                // Taille totale, version 0x00020001 et nombre magique 0x504C de l'en-tête EOT
                $this->assertSame(strlen($eot), unpack('V', $eot)[1]);
                $this->assertSame(0x00020001, unpack('V', $eot, 8)[1]);
                $this->assertSame(0x504C, unpack('v', $eot, 34)[1]);
                $size = unpack('V', $eot, 4)[1];
                $font = array_search(substr($eot, -$size), $ttf, true);
                $this->assertIsString($font);
                $fonts[$typeface][$style->localName] = $font;
            }
        }

        return $fonts;
    }

    private function relationshipType(DOMXPath $relationships, string $target): string
    {
        return $relationships->query("//rel:Relationship[@Target='{$target}']")->item(0)->getAttribute('Type');
    }

    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadXML($xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('a', self::NS_DRAWING);
        $xpath->registerNamespace('p', self::NS_PRESENTATION);

        return $xpath;
    }
}
