<?php

namespace Tests\Feature\Mass;

use App\Enums\MassSlideOrigin;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassSlide;
use App\Models\Song;
use App\Models\SongSection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125) : texte, retours à la ligne, style d'une zone de texte,
// zones ajoutées ou supprimées ; une diapositive générée devient retouchée dès qu'elle diffère de son gabarit
class UpdateMassSlideTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string UNKNOWN_UUID = '0193a5b2-7c1d-7e4f-8a9b-0c1d2e3f4a5b';

    private User $member;

    private Mass $mass;

    private SongSection $chorus;

    private SongSection $verse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
        Sanctum::actingAs($this->member);
    }

    // Texte changé, ligne ajoutée, taille, gras, couleur et alignement : enregistrés tels quels, la diapositive est retouchée
    public function test_a_retouch_is_saved_and_the_slide_becomes_retouched(): void
    {
        $slides = $this->openSlides();
        $objects = $slides[0]['objects'];
        $objects[1] = array_merge($objects[1], [
            'text'  => "Venez, divin Messie,\n\nSauvez nos jours infortunés !",
            'size'  => 44,
            'bold'  => true,
            'color' => '#e7c766',
            'align' => 'center',
        ]);

        $after = $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertOk()->json('data');

        $this->assertSame(array_column($slides, 'uuid'), array_column($after, 'uuid'));
        $this->assertTrue($after[0]['retouched']);
        $this->assertNull($after[0]['status']);
        $this->assertSame($objects, $after[0]['objects']);
        // Les autres diapositives ne bougent pas
        $this->assertSame([$slides[1], $slides[2],], [$after[1], $after[2],]);
        $this->assertTrue(MassSlide::query()->where('uuid', $slides[0]['uuid'])->value('retouched'));
        // Relue à l'ouverture suivante, telle qu'enregistrée
        $this->assertSame($after, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    // Une ligne vide en tête, un retrait, des espaces en fin de ligne se gardent ; un texte vide aussi ; « \r\n » devient « \n »
    public function test_the_text_keeps_its_line_breaks_and_spaces(): void
    {
        $slides = $this->openSlides();
        $objects = $slides[0]['objects'];
        $objects[0]['text'] = '';
        $objects[1]['text'] = "\n  Venez, divin Messie,  \r\nSauver nos jours infortunés ;\n";

        $after = $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertOk()->json('data.0.objects');

        $this->assertSame('', $after[0]['text']);
        $this->assertSame("\n  Venez, divin Messie,  \nSauver nos jours infortunés ;\n", $after[1]['text']);
    }

    // Forme enregistrée : clés du gabarit dans son ordre, autre clé ignorée, couleur en minuscules, 1.0 lu comme 1
    public function test_values_are_stored_in_their_canonical_form(): void
    {
        $slides = $this->openSlides();
        $objects = $slides[0]['objects'];
        $objects[0] = array_reverse($objects[0], true) + ['shadow' => true,];
        $objects[0]['line_height'] = 1.0;
        $objects[1]['color'] = '#ABCDEF';
        $objects[1]['x'] = 90.5;

        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertOk();

        $stored = MassSlide::query()->where('uuid', $slides[0]['uuid'])->firstOrFail()->objects;
        $this->assertSame(array_keys($slides[0]['objects'][0]), array_keys($stored[0]));
        $this->assertSame(1, $stored[0]['line_height']);
        $this->assertSame('#abcdef', $stored[1]['color']);
        $this->assertSame(90.5, $stored[1]['x']);
        $this->assertSame(1.335, $stored[1]['line_height']);
    }

    // Une zone de texte ajoutée passe au-dessus des autres (dernière de la liste) ; supprimer le surtitre le retire
    public function test_a_text_box_is_added_then_a_text_box_is_deleted(): void
    {
        $slides = $this->openSlides();
        $uuid = $slides[0]['uuid'];
        $objects = [...$slides[0]['objects'], $this->textBox('text-1', 'Debout'),];

        $after = $this->putJson($this->slideUrl($uuid), ['objects' => $objects,])->assertOk()->json('data.0');

        $this->assertSame(['label', 'lyrics', 'text-1',], array_column($after['objects'], 'id'));
        $this->assertSame($objects[2], $after['objects'][2]);
        $this->assertTrue($after['retouched']);

        $after = $this->putJson($this->slideUrl($uuid), ['objects' => array_slice($objects, 1),])->assertOk()->json('data.0');

        $this->assertSame(['lyrics', 'text-1',], array_column($after['objects'], 'id'));

        // Une diapositive vide reste possible : le fond et le logo du masque restent
        $this->putJson($this->slideUrl($uuid), ['objects' => [],])->assertOk()->assertJsonPath('data.0.objects', []);
    }

    // Retouche défaite (« Annuler ») : revenue à son gabarit, la diapositive n'est plus retouchée et suit de nouveau la messe
    public function test_back_to_its_template_the_slide_follows_the_mass_again(): void
    {
        $slides = $this->openSlides();
        $uuid = $slides[1]['uuid'];
        $retouched = $slides[1]['objects'];
        $retouched[1]['text'] = 'Retouché à la main';
        $this->putJson($this->slideUrl($uuid), ['objects' => $retouched,])->assertOk();

        $after = $this->putJson($this->slideUrl($uuid), ['objects' => $slides[1]['objects'],])->assertOk()->json('data.1');

        $this->assertFalse($after['retouched']);
        $this->assertSame($slides[1]['objects'], $after['objects']);

        $this->verse->update(['lyrics' => "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,"]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data.1');

        $this->assertNull($after['status']);
        $this->assertSame("Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,", $after['objects'][1]['text']);
    }

    // Retouchée par l'éditeur, une diapositive n'est plus changée par la messe : « À mettre à jour » quand sa source change
    public function test_a_slide_retouched_in_the_editor_waits_for_the_person(): void
    {
        $slides = $this->openSlides();
        $objects = $slides[1]['objects'];
        $objects[1]['text'] = 'Retouché à la main';
        $this->putJson($this->slideUrl($slides[1]['uuid']), ['objects' => $objects,])->assertOk();

        $this->verse->update(['lyrics' => "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,"]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data.1');

        $this->assertSame('outdated', $after['status']);
        $this->assertTrue($after['retouched']);
        $this->assertSame($objects, $after['objects']);
    }

    // « À mettre à jour », la diapositive le reste après une nouvelle retouche ; amenée au nouveau gabarit, elle suit la messe
    public function test_an_outdated_slide_stays_outdated_until_it_matches_the_new_template(): void
    {
        $slides = $this->openSlides();
        $uuid = $slides[1]['uuid'];
        $objects = $slides[1]['objects'];
        $objects[1]['text'] = 'Retouché à la main';
        $this->putJson($this->slideUrl($uuid), ['objects' => $objects,])->assertOk();
        $this->verse->update(['lyrics' => "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,"]);

        $objects[1]['text'] = 'Retouché deux fois';
        $this->putJson($this->slideUrl($uuid), ['objects' => $objects,])->assertOk()->assertJsonPath('data.1.status', 'outdated');

        $template = $slides[1]['objects'];
        $template[1]['text'] = "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,";
        $after = $this->putJson($this->slideUrl($uuid), ['objects' => $template,])->assertOk()->json('data.1');

        $this->assertFalse($after['retouched']);
        $this->assertNull($after['status']);
        $this->assertSame($template, $after['objects']);
    }

    // Retirée de la messe, une diapositive n'a plus de gabarit : elle reste retouchée, même ramenée à son contenu d'origine
    public function test_a_slide_removed_from_the_mass_stays_retouched(): void
    {
        $slides = $this->openSlides();
        $uuid = $slides[1]['uuid'];
        $objects = $slides[1]['objects'];
        $objects[1]['text'] = 'Retouché à la main';
        $this->putJson($this->slideUrl($uuid), ['objects' => $objects,])->assertOk();
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse, false,],]);
        $this->assertSame('removed', $this->getJson($this->url('/slides'))->json('data.1.status'));

        $after = $this->putJson($this->slideUrl($uuid), ['objects' => $slides[1]['objects'],])->assertOk()->json('data.1');

        $this->assertSame($uuid, $after['uuid']);
        $this->assertTrue($after['retouched']);
        $this->assertSame('removed', $after['status']);
        $this->assertSame($uuid, $this->getJson($this->url('/slides'))->json('data.1.uuid'));
    }

    // Une diapositive ajoutée à la main s'enregistre sans être « retouchée » : elle n'a pas de gabarit
    public function test_an_added_slide_is_saved_without_being_retouched(): void
    {
        $this->openSlides();
        $added = MassSlide::create([
            'mass_id'  => $this->mass->id,
            'position' => 4,
            'origin'   => MassSlideOrigin::Added,
            'objects'  => [$this->textBox('note', 'Annonce'),],
        ]);
        $objects = [$this->textBox('note', 'Quête pour les missions', ['size' => 60, 'italic' => true,]),];

        $after = $this->putJson($this->slideUrl($added->uuid), ['objects' => $objects,])->assertOk()->json('data.3');

        $this->assertSame($added->uuid, $after['uuid']);
        $this->assertSame('added', $after['origin']);
        $this->assertFalse($after['retouched']);
        $this->assertSame($objects, $after['objects']);
    }

    /**
     * Chaque saisie invalide est refusée avec son message, et rien n'est enregistré
     *
     * @param  callable(list<array<string, mixed>>): array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_objects_are_refused(callable $payload, string $key, string $message): void
    {
        $slides = $this->openSlides();

        $this->putJson($this->slideUrl($slides[0]['uuid']), $payload($slides[0]['objects']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message,]);

        $this->assertSame($slides, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    /**
     * @return array<string, array{0: callable, 1: string, 2: string}>
     */
    public static function invalidPayloads(): array
    {
        $with = fn (int $index, array $changes, array $unset = []) => function (array $objects) use ($index, $changes, $unset) {
            $objects[$index] = array_diff_key(array_merge($objects[$index], $changes), array_flip($unset));

            return ['objects' => $objects,];
        };
        $box = fn (int $index) => [
            'id' => "text-{$index}", 'type' => 'text', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 100, 'text' => 'A',
            'font' => 'Source Sans 3', 'size' => 40, 'bold' => false, 'italic' => false, 'color' => '#ffffff', 'align' => 'left',
            'uppercase' => false, 'letter_spacing' => 0, 'line_height' => 1.2,
        ];
        $size = 'La taille du texte doit être un nombre entier de 8 à 120 points.';

        return [
            'objets absents'              => [fn () => [], 'objects', 'Les objets de la diapositive sont obligatoires.',],
            'objets en texte'             => [fn () => ['objects' => 'abc',], 'objects', 'Les objets de la diapositive sont invalides.',],
            'objets nommés'               => [fn (array $objects) => ['objects' => ['a' => $objects[0],],], 'objects', 'Les objets de la diapositive sont invalides.',],
            'plus de 50 objets'           => [fn () => ['objects' => array_map($box, range(1, 51)),], 'objects', 'Une diapositive ne peut pas avoir plus de 50 objets.',],
            'objet en texte'              => [fn () => ['objects' => ['texte',],], 'objects.0', 'Cet objet est invalide.',],
            'identifiant absent'          => [$with(0, [], ['id',]), 'objects.0.id', 'L\'identifiant de cet objet est invalide.',],
            'identifiant avec un espace'  => [$with(0, ['id' => 'mon texte',]), 'objects.0.id', 'L\'identifiant de cet objet est invalide.',],
            'identifiant en double'       => [$with(1, ['id' => 'label',]), 'objects.1.id', 'Deux objets de la diapositive ont le même identifiant.',],
            'image'                       => [$with(0, ['type' => 'image',]), 'objects.0.type', 'Une diapositive ne contient que des zones de texte.',],
            'position en texte'           => [$with(0, ['x' => '90',]), 'objects.0.x', 'La position de cette zone de texte est invalide.',],
            'position négative'           => [$with(0, ['y' => -1,]), 'objects.0.y', 'La position de cette zone de texte est invalide.',],
            'largeur nulle'               => [$with(0, ['width' => 0,]), 'objects.0.width', 'La largeur de cette zone de texte est invalide.',],
            'hauteur absente'             => [$with(0, [], ['height',]), 'objects.0.height', 'La hauteur de cette zone de texte est invalide.',],
            'zone qui dépasse à droite'   => [$with(0, ['x' => 200,]), 'objects.0', 'Cette zone de texte dépasse de la diapositive.',],
            'zone qui dépasse en bas'     => [$with(1, ['y' => 300,]), 'objects.1', 'Cette zone de texte dépasse de la diapositive.',],
            'texte absent'                => [$with(0, [], ['text',]), 'objects.0.text', 'Le texte de cette zone est invalide.',],
            'texte en liste'              => [$with(0, ['text' => ['A',],]), 'objects.0.text', 'Le texte de cette zone est invalide.',],
            'texte trop long'             => [$with(1, ['text' => str_repeat('a', 20001),]), 'objects.1.text', 'Le texte d\'une zone ne peut pas dépasser 20000 caractères.',],
            'police hors de la charte'    => [$with(0, ['font' => 'Arial',]), 'objects.0.font', 'La police doit être Cormorant Garamond ou Source Sans 3.',],
            'taille trop petite'          => [$with(0, ['size' => 7,]), 'objects.0.size', $size,],
            'taille trop grande'          => [$with(0, ['size' => 121,]), 'objects.0.size', $size,],
            'taille à virgule'            => [$with(0, ['size' => 20.5,]), 'objects.0.size', $size,],
            'taille en texte'             => [$with(0, ['size' => '20',]), 'objects.0.size', $size,],
            'gras en texte'               => [$with(0, ['bold' => 'true',]), 'objects.0.bold', 'Le gras doit être activé ou non.',],
            'italique en nombre'          => [$with(0, ['italic' => 1,]), 'objects.0.italic', 'L\'italique doit être activé ou non.',],
            'couleur nommée'              => [$with(0, ['color' => 'red',]), 'objects.0.color', 'La couleur doit être au format #rrggbb.',],
            'couleur courte'              => [$with(0, ['color' => '#fff',]), 'objects.0.color', 'La couleur doit être au format #rrggbb.',],
            'texte justifié'              => [$with(0, ['align' => 'justify',]), 'objects.0.align', 'L\'alignement doit être à gauche, centré ou à droite.',],
            'capitales absentes'          => [$with(0, [], ['uppercase',]), 'objects.0.uppercase', 'Les capitales doivent être activées ou non.',],
            'espacement trop grand'       => [$with(0, ['letter_spacing' => 21,]), 'objects.0.letter_spacing', 'L\'espacement des lettres doit être compris entre 0 et 20 points.',],
            'interligne trop petit'       => [$with(1, ['line_height' => 0.5,]), 'objects.1.line_height', 'L\'interligne doit être compris entre 0,8 et 3.',],
        ];
    }

    // Les trois rôles enregistrent, avec le droit « modifier les messes » de départ
    #[DataProvider('roles')]
    public function test_every_role_with_the_right_saves_a_slide(RoleName $role): void
    {
        $slides = $this->openSlides();
        Sanctum::actingAs($this->userWithRole($role));
        $objects = $slides[0]['objects'];
        $objects[1]['text'] = 'Retouché';

        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertOk()->assertJsonPath('data.0.retouched', true);
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function roles(): array
    {
        return [
            'admin'  => [RoleName::Admin,],
            'bureau' => [RoleName::Bureau,],
            'membre' => [RoleName::Member,],
        ];
    }

    // Sans le droit : 403, avant tout 404 et toute validation ; rien n'est enregistré
    public function test_without_the_right_the_slide_is_not_saved(): void
    {
        $slides = $this->openSlides();
        Role::findByName(RoleName::Member->value, 'web')->revokePermissionTo(PermissionName::EditMasses->value);
        Sanctum::actingAs($this->member->fresh());
        $objects = $slides[0]['objects'];
        $objects[1]['text'] = 'Retouché';

        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertForbidden();
        $this->putJson($this->slideUrl(self::UNKNOWN_UUID), [])->assertForbidden();
        $this->assertFalse(MassSlide::query()->where('uuid', $slides[0]['uuid'])->value('retouched'));

        $this->app['auth']->forgetGuards();
        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $objects,])->assertUnauthorized();
    }

    // Diapositive inconnue, d'une autre messe ou supprimée : 404 ; UUID en majuscules : la même diapositive
    public function test_unknown_foreign_or_deleted_slide_is_not_found(): void
    {
        $slides = $this->openSlides();
        $other = $this->createMass($this->member, '2026-12-06');
        $this->assignSong($other, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, 'Kyrie eleison.',],]));
        $foreign = $this->getJson("/api/masses/{$other->uuid}/slides")->assertOk()->json('data.0');
        $this->deleteJson($this->slideUrl($slides[2]['uuid']))->assertOk();

        $this->putJson($this->slideUrl(self::UNKNOWN_UUID), ['objects' => [],])->assertNotFound();
        $this->putJson($this->slideUrl($foreign['uuid']), ['objects' => $foreign['objects'],])->assertNotFound();
        $this->putJson($this->slideUrl($slides[2]['uuid']), ['objects' => $slides[2]['objects'],])->assertNotFound();
        $this->putJson($this->url('/slides/not-a-uuid'), ['objects' => [],])->assertNotFound();
        $this->putJson('/api/masses/'.self::UNKNOWN_UUID.'/slides/'.$slides[0]['uuid'], ['objects' => [],])->assertNotFound();
        $this->putJson($this->slideUrl(strtoupper($slides[0]['uuid'])), ['objects' => $slides[0]['objects'],])->assertOk();
    }

    // Deux enregistrements sur les diapositives d'une messe passent l'un après l'autre : la messe est verrouillée
    public function test_the_mass_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $slides = $this->openSlides();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => $slides[0]['objects'],])->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'),
        ));
    }

    // Chant d'entrée « Venez, divin Messie » (refrain, couplet) et Kyrie : trois diapositives, ouvertes une première fois
    private function openSlides(): array
    {
        $venez = $this->song('Venez, divin Messie', [
            [SectionType::Chorus, "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !",],
            [SectionType::Verse, "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,",],
        ]);
        [$this->chorus, $this->verse] = $venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $venez);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, 'Kyrie eleison.',],]));

        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->assertCount(3, $slides);

        return $slides;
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
     * Une zone de texte comme l'éditeur l'ajoute
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function textBox(string $id, string $text, array $changes = []): array
    {
        return array_merge([
            'id'             => $id,
            'type'           => 'text',
            'x'              => 90,
            'y'              => 300,
            'width'          => 1100,
            'height'         => 120,
            'text'           => $text,
            'font'           => 'Source Sans 3',
            'size'           => 40,
            'bold'           => false,
            'italic'         => false,
            'color'          => '#ffffff',
            'align'          => 'left',
            'uppercase'      => false,
            'letter_spacing' => 0,
            'line_height'    => 1.2,
        ], $changes);
    }

    private function slideUrl(string $uuid): string
    {
        return $this->url("/slides/{$uuid}");
    }

    private function url(string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}{$suffix}";
    }
}
