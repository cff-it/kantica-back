<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSlide;
use App\Models\Song;
use App\Models\SongSection;
use App\Models\User;
use Closure;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Ordre des diapositives choisi depuis les miniatures (KAN-126) : diapositive ajoutée (vierge ou copiée) à l'endroit voulu,
// déplacée, supprimée puis remise. L'ordre obtenu est exactement celui demandé, et une diapositive ajoutée n'est jamais
// touchée par la mise à jour d'après la messe
class MassSlideOrderTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string UNKNOWN_UUID = '0193a5b2-7c1d-7e4f-8a9b-0c1d2e3f4a5b';

    private const string CHANGED = 'Les diapositives ont changé entre-temps : rechargez la page.';

    private User $member;

    private Mass $mass;

    private SongSection $chorus;

    private SongSection $verse1;

    private SongSection $verse2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
        Sanctum::actingAs($this->member);
    }

    // « Nouvelle diapositive » : une diapositive ajoutée, sans objet, juste derrière celle choisie ; 201 avec son UUID
    public function test_a_blank_slide_is_added_where_it_was_asked(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');

        $response = $this->postJson($this->url('/slides'), ['after' => $s1, 'objects' => [],])->assertCreated();

        $uuid = $response->json('meta.slide');
        $slides = $response->json('data');
        $this->assertSame([$s0, $s1, $uuid, $s2, $s3, $s4, $s5,], array_column($slides, 'uuid'));
        $this->assertSame(
            ['uuid' => $uuid, 'origin' => 'added', 'part_id' => null, 'retouched' => false, 'status' => null, 'objects' => [],],
            $slides[2],
        );
        $this->assertSame([1, 2, 3, 4, 5, 6, 7,], $this->rows()->pluck('position')->all());
        // Relue, la liste est la même
        $this->assertSame($slides, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    // Sans diapositive choisie, la nouvelle va au début
    public function test_a_slide_is_added_at_the_start(): void
    {
        $uuids = array_column($this->openSlides(), 'uuid');

        $response = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated();

        $this->assertSame([$response->json('meta.slide'), ...$uuids,], array_column($response->json('data'), 'uuid'));
    }

    // « Dupliquer » : la copie reçoit les objets de la diapositive copiée et se place derrière elle ; ajoutée, elle ne suit pas
    // la messe, quand l'original la suit
    public function test_a_duplicated_slide_keeps_its_copy_when_the_mass_changes(): void
    {
        $slides = $this->openSlides();
        $objects = $slides[3]['objects'];

        $response = $this->postJson($this->url('/slides'), ['after' => strtoupper($slides[3]['uuid']), 'objects' => $objects,])
            ->assertCreated();

        $copy = $response->json('meta.slide');
        $this->assertSame($copy, $response->json('data.4.uuid'));
        $this->assertSame(['origin' => 'added', 'retouched' => false, 'objects' => $objects,], [
            'origin'    => $response->json('data.4.origin'),
            'retouched' => $response->json('data.4.retouched'),
            'objects'   => $response->json('data.4.objects'),
        ]);

        $this->verse2->update(['lyrics' => "Ah ! désarmez votre courroux ;\nNous soupirons à vos pieds,"]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$slides[3]['uuid'], $copy,], [$after[3]['uuid'], $after[4]['uuid'],]);
        $this->assertSame("Ah ! désarmez votre courroux ;\nNous soupirons à vos pieds,", $after[3]['objects'][1]['text']);
        $this->assertSame($objects, $after[4]['objects']);
    }

    // Déplacée hors de l'ordre du programme, une diapositive générée reste où on l'a mise, même quand la messe change, et son
    // texte suit toujours la messe
    public function test_a_moved_slide_keeps_exactly_the_requested_order(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');

        $slides = $this->postJson($this->url("/slides/{$s5}/move"), ['after' => $s0,])->assertOk()->json('data');

        $this->assertSame([$s0, $s5, $s1, $s2, $s3, $s4,], array_column($slides, 'uuid'));
        $this->assertTrue($this->moved($s5));
        $this->assertSame($slides, $this->getJson($this->url('/slides'))->assertOk()->json('data'));

        // Le premier couplet décoché, l'Envoi changé : l'Envoi reste derrière le premier refrain, avec son nouveau texte
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, false,], [$this->chorus, true,], [$this->verse2, true,],]);
        $this->part($this->mass, 'Envoi')->massSong->song->sections->first()->update(['lyrics' => 'Alma Redemptoris Mater, quae pervia caeli',]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$s0, $s5, $s2, $s3, $s4,], array_column($after, 'uuid'));
        $this->assertSame('Alma Redemptoris Mater, quae pervia caeli', $after[1]['objects'][1]['text']);
    }

    // Remise à sa place dans le programme, une diapositive déplacée le suit de nouveau
    public function test_a_slide_put_back_in_the_program_order_follows_it_again(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');
        $this->postJson($this->url("/slides/{$s5}/move"), ['after' => null,])->assertOk();
        $this->assertTrue($this->moved($s5));

        $slides = $this->postJson($this->url("/slides/{$s5}/move"), ['after' => $s4,])->assertOk()->json('data');

        $this->assertSame([$s0, $s1, $s2, $s3, $s4, $s5,], array_column($slides, 'uuid'));
        $this->assertFalse($this->moved($s5));
        $this->swapPositions('Kyrie', 'Envoi');
        $this->assertSame([$s0, $s1, $s2, $s3, $s5, $s4,], array_column($this->getJson($this->url('/slides'))->json('data'), 'uuid'));
    }

    // Déplacée sans quitter l'ordre du programme (devant une diapositive ajoutée), une diapositive générée le suit toujours
    public function test_a_slide_moved_within_the_program_order_still_follows_it(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');
        $added = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated()->json('meta.slide');

        $slides = $this->postJson($this->url("/slides/{$s0}/move"), ['after' => null,])->assertOk()->json('data');

        $this->assertSame([$s0, $added, $s1, $s2, $s3, $s4, $s5,], array_column($slides, 'uuid'));
        $this->assertFalse($this->moved($s0));
        $this->swapPositions('Kyrie', 'Envoi');
        $this->assertSame(
            [$s0, $added, $s1, $s2, $s3, $s5, $s4,],
            array_column($this->getJson($this->url('/slides'))->json('data'), 'uuid'),
        );
    }

    // Un déplacement d'une place n'écrit que les deux diapositives échangées : les autres gardent leur rang (revue de la PR)
    public function test_moving_a_slide_by_one_place_writes_only_the_two_swapped_slides(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete)/i', $query->sql) && str_contains($query->sql, 'mass_slides')) {
                $writes[] = $query->sql;
            }
        });

        $slides = $this->postJson($this->url("/slides/{$s3}/move"), ['after' => $s4,])->assertOk()->json('data');

        $this->assertSame([$s0, $s1, $s2, $s4, $s3, $s5,], array_column($slides, 'uuid'));
        $this->assertCount(2, $writes);
    }

    // « Annuler » une suppression : la diapositive revient à sa place, avec son contenu et ses retouches
    public function test_a_deleted_slide_comes_back_where_it_was_with_its_retouches(): void
    {
        $slides = $this->openSlides();
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($slides, 'uuid');
        $objects = $slides[2]['objects'];
        $objects[1]['text'] = 'Retouché à la main';
        $this->putJson($this->url("/slides/{$s2}"), ['objects' => $objects,])->assertOk();
        $this->deleteJson($this->url("/slides/{$s2}"))->assertOk();
        $added = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated()->json('meta.slide');
        $this->deleteJson($this->url("/slides/{$added}"))->assertOk();

        $this->postJson($this->url("/slides/{$added}/restore"), ['after' => null,])->assertOk();
        $after = $this->postJson($this->url("/slides/{$s2}/restore"), ['after' => $s1,])->assertOk()->json('data');

        $this->assertSame([$added, $s0, $s1, $s2, $s3, $s4, $s5,], array_column($after, 'uuid'));
        $this->assertSame(['origin' => 'generated', 'retouched' => true, 'status' => null, 'objects' => $objects,], [
            'origin'    => $after[3]['origin'],
            'retouched' => $after[3]['retouched'],
            'status'    => $after[3]['status'],
            'objects'   => $after[3]['objects'],
        ]);
        $this->assertFalse($this->moved($s2));
        $this->assertNotSoftDeleted('mass_slides', ['uuid' => $s2,]);
        $this->assertNotSoftDeleted('mass_slides', ['uuid' => $added,]);
    }

    // Supprimée puis retirée de la messe, une diapositive non retouchée ne peut plus revenir (422) ; une fois la corbeille
    // vidée (écran rouvert), elle n'existe plus (404)
    public function test_a_slide_whose_source_left_the_mass_cannot_come_back(): void
    {
        [, , , $s3, $s4] = array_column($this->openSlides(), 'uuid');
        $this->deleteJson($this->url("/slides/{$s4}"))->assertOk();
        $this->deleteJson($this->url('/parts/'.$this->part($this->mass, 'Kyrie')->id.'/song'))->assertOk();

        $this->postJson($this->url("/slides/{$s4}/restore"), ['after' => $s3,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slide' => 'Cette diapositive a été retirée de la messe : elle ne peut plus être remise.',]);
        $this->assertSoftDeleted('mass_slides', ['uuid' => $s4,]);

        $this->getJson($this->url('/slides'))->assertOk();
        $this->postJson($this->url("/slides/{$s4}/restore"), ['after' => $s3,])->assertNotFound();
    }

    // Retouchée, elle revient, « Retirée de la messe », à la place demandée
    public function test_a_retouched_slide_whose_source_left_the_mass_comes_back_as_removed(): void
    {
        $slides = $this->openSlides();
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($slides, 'uuid');
        $objects = $slides[4]['objects'];
        $objects[1]['text'] = 'Kyrie retouché';
        $this->putJson($this->url("/slides/{$s4}"), ['objects' => $objects,])->assertOk();
        $this->deleteJson($this->url("/slides/{$s4}"))->assertOk();
        $this->deleteJson($this->url('/parts/'.$this->part($this->mass, 'Kyrie')->id.'/song'))->assertOk();

        $after = $this->postJson($this->url("/slides/{$s4}/restore"), ['after' => $s3,])->assertOk()->json('data');

        $this->assertSame([$s0, $s1, $s2, $s3, $s4, $s5,], array_column($after, 'uuid'));
        $this->assertSame(['removed', $objects,], [$after[4]['status'], $after[4]['objects'],]);
    }

    // Remettre une diapositive qui n'est pas en corbeille la déplace simplement
    public function test_restoring_a_slide_that_was_not_deleted_moves_it(): void
    {
        [$s0, $s1, $s2, $s3, $s4, $s5] = array_column($this->openSlides(), 'uuid');

        $slides = $this->postJson($this->url("/slides/{$s5}/restore"), ['after' => $s0,])->assertOk()->json('data');

        $this->assertSame([$s0, $s5, $s1, $s2, $s3, $s4,], array_column($slides, 'uuid'));
    }

    /**
     * La place doit être une diapositive actuelle de la messe, donnée par son UUID : sinon 422 sur `after`, pour l'ajout, le
     * déplacement et la remise, et rien ne change
     *
     * @param  Closure(list<string>, string): array<string, mixed>  $place
     */
    #[DataProvider('invalidPlaces')]
    public function test_an_invalid_place_is_refused(Closure $place, string $message): void
    {
        $uuids = array_column($this->openSlides(), 'uuid');
        $this->deleteJson($this->url("/slides/{$uuids[5]}"))->assertOk();
        $foreign = $this->foreignSlide();
        $before = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        foreach (['/slides' => ['objects' => [],], "/slides/{$uuids[1]}/move" => [], "/slides/{$uuids[1]}/restore" => [],] as $suffix => $body) {
            $this->postJson($this->url($suffix), [...$body, ...$place($uuids, $foreign),])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['after' => $message,]);
        }

        $this->assertSame($before, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    /**
     * @return array<string, array{0: Closure, 1: string}>
     */
    public static function invalidPlaces(): array
    {
        $invalid = 'La place de la diapositive est invalide.';

        return [
            'diapositive inconnue'          => [fn () => ['after' => self::UNKNOWN_UUID,], self::CHANGED,],
            'diapositive en corbeille'      => [fn (array $uuids) => ['after' => $uuids[5],], self::CHANGED,],
            'diapositive d\'une autre messe' => [fn (array $uuids, string $foreign) => ['after' => $foreign,], self::CHANGED,],
            'place absente'                 => [fn () => [], 'La place de la diapositive est obligatoire.',],
            'place qui n\'est pas un UUID'   => [fn () => ['after' => 'premiere',], $invalid,],
            'place en nombre'               => [fn () => ['after' => 12,], $invalid,],
            'place en liste'                => [fn (array $uuids) => ['after' => [$uuids[0],],], $invalid,],
        ];
    }

    // Une diapositive ne se place pas derrière elle-même, en majuscules comprises, en corbeille comprise
    public function test_a_slide_cannot_be_placed_behind_itself(): void
    {
        $uuids = array_column($this->openSlides(), 'uuid');
        $this->deleteJson($this->url("/slides/{$uuids[5]}"))->assertOk();
        $message = 'Une diapositive ne peut pas être placée derrière elle-même.';

        $this->postJson($this->url("/slides/{$uuids[1]}/move"), ['after' => strtoupper($uuids[1]),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['after' => $message,]);
        $this->postJson($this->url("/slides/{$uuids[1]}/restore"), ['after' => $uuids[1],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['after' => $message,]);
        $this->postJson($this->url("/slides/{$uuids[5]}/restore"), ['after' => $uuids[5],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['after' => $message,]);
        $this->assertSoftDeleted('mass_slides', ['uuid' => $uuids[5],]);
    }

    /**
     * Les objets d'une diapositive ajoutée suivent les règles de l'éditeur (KAN-125, tous les cas dans UpdateMassSlideTest) ;
     * rien n'est ajouté
     *
     * @param  list<array<string, mixed>>|null  $objects
     */
    #[DataProvider('invalidObjects')]
    public function test_invalid_objects_are_refused(?array $objects, string $key, string $message): void
    {
        $this->openSlides();
        $body = $objects === null ? ['after' => null,] : ['after' => null, 'objects' => $objects,];

        $this->postJson($this->url('/slides'), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message,]);

        $this->assertSame(6, MassSlide::withTrashed()->count());
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>|null, 1: string, 2: string}>
     */
    public static function invalidObjects(): array
    {
        return [
            'objets absents'     => [null, 'objects', 'Les objets de la diapositive sont obligatoires.',],
            'image'              => [[self::textBox('photo', ['type' => 'image',]),], 'objects.0.type', 'Une diapositive ne contient que des zones de texte.',],
            'taille en texte'    => [[self::textBox('note', ['size' => '40',]),], 'objects.0.size', 'La taille du texte doit être un nombre entier de 8 à 120 points.',],
            'zone qui dépasse'   => [[self::textBox('note', ['x' => 200,]),], 'objects.0', 'Cette zone de texte dépasse de la diapositive.',],
            'identifiant double' => [[self::textBox('note'), self::textBox('note'),], 'objects.1.id', 'Deux objets de la diapositive ont le même identifiant.',],
        ];
    }

    // 300 diapositives au plus par messe : ni ajout ni remise au-delà ; un déplacement reste possible
    public function test_a_mass_has_at_most_300_slides(): void
    {
        $uuids = array_column($this->openSlides(), 'uuid');
        $this->addSlidesInDatabase(294);
        $message = 'Une messe ne peut pas avoir plus de 300 diapositives.';

        $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slide' => $message,]);
        $this->deleteJson($this->url("/slides/{$uuids[5]}"))->assertOk();
        $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated();
        $this->postJson($this->url("/slides/{$uuids[5]}/restore"), ['after' => $uuids[4],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slide' => $message,]);
        $this->postJson($this->url("/slides/{$uuids[0]}/move"), ['after' => $uuids[4],])->assertOk();

        $this->assertSame(300, MassSlide::query()->where('mass_id', $this->mass->id)->count());
        $this->assertSoftDeleted('mass_slides', ['uuid' => $uuids[5],]);
    }

    // Diapositive inconnue, d'une autre messe, en corbeille (déplacement) ou retirée pour de bon (remise) : 404
    public function test_unknown_foreign_or_deleted_slide_is_not_found(): void
    {
        $uuids = array_column($this->openSlides(), 'uuid');
        $foreign = $this->foreignSlide();
        $added = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated()->json('meta.slide');
        $this->deleteJson($this->url("/slides/{$added}"))->assertOk();
        $this->deleteJson($this->url("/slides/{$uuids[0]}"))->assertOk();

        foreach (['move', 'restore',] as $route) {
            $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID."/{$route}"), ['after' => null,])->assertNotFound();
            $this->postJson($this->url("/slides/{$foreign}/{$route}"), ['after' => null,])->assertNotFound();
            $this->postJson($this->url("/slides/not-a-uuid/{$route}"), ['after' => null,])->assertNotFound();
        }

        $this->postJson($this->url("/slides/{$uuids[0]}/move"), ['after' => null,])->assertNotFound();
        // Une diapositive ajoutée en corbeille ne bloque rien : l'écran rouvert la retire pour de bon
        $this->getJson($this->url('/slides'))->assertOk();
        $this->postJson($this->url("/slides/{$added}/restore"), ['after' => null,])->assertNotFound();
        $this->assertDatabaseMissing('mass_slides', ['uuid' => $added,]);
        // UUID en majuscules : la même diapositive
        $this->postJson($this->url('/slides/'.strtoupper($uuids[0]).'/restore'), ['after' => null,])->assertOk();
    }

    // Ajout, déplacement et remise verrouillent la messe avant de relire les diapositives
    public function test_the_mass_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $uuids = array_column($this->openSlides(), 'uuid');
        $locks = 0;
        DB::listen(function ($query) use (&$locks) {
            $sql = strtolower($query->sql);
            $locks += str_contains($sql, 'from "masses"') && str_contains($sql, 'for update') ? 1 : 0;
        });

        $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertCreated();
        $this->postJson($this->url("/slides/{$uuids[5]}/move"), ['after' => null,])->assertOk();
        $this->postJson($this->url("/slides/{$uuids[5]}/restore"), ['after' => $uuids[4],])->assertOk();

        $this->assertGreaterThanOrEqual(3, $locks);
    }

    // Chant d'entrée « Venez, divin Messie » (refrain, couplet 1, refrain, couplet 2), Kyrie et Envoi d'une seule strophe : six
    // diapositives, ouvertes une première fois
    private function openSlides(): array
    {
        $venez = $this->song('Venez, divin Messie', [
            [SectionType::Chorus, "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !",],
            [SectionType::Verse, "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,",],
            [SectionType::Verse, "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,",],
        ]);
        [$this->chorus, $this->verse1, $this->verse2] = $venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $venez);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, true,], [$this->chorus, true,], [$this->verse2, true,],]);
        $this->assignSong($this->mass, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, "Kyrie eleison.\n\nChriste eleison.",],]));
        $this->assignSong($this->mass, 'Envoi', $this->song('Alma Redemptoris Mater', [[SectionType::Chorus, 'Alma Redemptoris Mater,',],]));

        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->assertCount(6, $slides);

        return $slides;
    }

    // Une diapositive d'une autre messe
    private function foreignSlide(): string
    {
        $other = $this->createMass($this->member, '2026-12-06');
        $this->assignSong($other, 'Kyrie', $this->song('Kyrie VIII', [[SectionType::Verse, 'Kyrie eleison.',],]));

        return $this->getJson("/api/masses/{$other->uuid}/slides")->assertOk()->json('data.0.uuid');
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
    private static function textBox(string $id, array $changes = []): array
    {
        return array_merge([
            'id'             => $id,
            'type'           => 'text',
            'x'              => 90,
            'y'              => 300,
            'width'          => 1100,
            'height'         => 120,
            'text'           => 'Annonces',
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

    // Diapositives ajoutées écrites directement en base, à la suite des autres
    private function addSlidesInDatabase(int $count): void
    {
        $start = $this->rows()->count();
        $rows = array_map(fn (int $index) => [
            'uuid'       => (string) Str::uuid(),
            'mass_id'    => $this->mass->id,
            'position'   => $start + $index,
            'origin'     => 'added',
            'retouched'  => false,
            'moved'      => false,
            'objects'    => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ], range(1, $count));

        foreach (array_chunk($rows, 50) as $chunk) {
            MassSlide::query()->insert($chunk);
        }
    }

    private function moved(string $uuid): bool
    {
        return MassSlide::query()->where('uuid', $uuid)->firstOrFail()->moved;
    }

    private function swapPositions(string $first, string $second): void
    {
        $a = $this->part($this->mass, $first);
        $b = $this->part($this->mass, $second);
        [$positionA, $positionB] = [$a->position, $b->position];
        MassPart::query()->whereKey($a->id)->update(['position' => $positionB,]);
        MassPart::query()->whereKey($b->id)->update(['position' => $positionA,]);
    }

    /**
     * @return Collection<int, MassSlide>
     */
    private function rows(): Collection
    {
        return MassSlide::query()->where('mass_id', $this->mass->id)->orderBy('position')->get();
    }

    private function url(string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}{$suffix}";
    }
}
