<?php

namespace Tests\Feature\Mass;

use App\Enums\MassSlideOrigin;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSlide;
use App\Models\Song;
use App\Models\SongSection;
use App\Models\User;
use App\Support\SlideTemplate;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Diapositives enregistrées d'une messe (KAN-124) : générées à la première ouverture de leur écran, puis mises à jour d'après la
// messe ; une diapositive retouchée n'est jamais changée sans la personne
class MassSlidesTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string UNKNOWN_UUID = '0193a5b2-7c1d-7e4f-8a9b-0c1d2e3f4a5b';

    private User $member;

    private Mass $mass;

    private Song $venez;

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

    // Première ouverture : une diapositive par diapositive du programme, dans son ordre, au gabarit du PPTX
    public function test_the_first_opening_generates_the_slides_of_the_program(): void
    {
        $this->compose();
        $program = $this->getJson($this->url('/program'))->assertOk()->json('data.slides');

        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertCount(6, $slides);
        $this->assertSame(
            array_map(fn (array $slide) => [$slide['label'], implode("\n", $slide['lines']), $slide['font_size'],], $program),
            array_map(fn (array $slide) => [$slide['objects'][0]['text'], $slide['objects'][1]['text'], $slide['objects'][1]['size'],], $slides),
        );
        $this->assertSame([
            'uuid'      => $slides[0]['uuid'],
            'origin'    => 'generated',
            'part_id'   => $this->part($this->mass, 'Chant d\'entrée')->id,
            'retouched' => false,
            'status'    => null,
            'objects'   => [
                [
                    'id'             => 'label',
                    'type'           => 'text',
                    'x'              => 90,
                    'y'              => 154,
                    'width'          => 1100,
                    'height'         => 50,
                    'text'           => 'Chant d\'entrée · Refrain',
                    'font'           => 'Source Sans 3',
                    'size'           => 20,
                    'bold'           => true,
                    'italic'         => false,
                    'color'          => '#e7c766',
                    'align'          => 'left',
                    'uppercase'      => true,
                    'letter_spacing' => 2,
                    // 1.0 dans le gabarit : JSON l'écrit 1
                    'line_height'    => 1,
                ],
                [
                    'id'             => 'lyrics',
                    'type'           => 'text',
                    'x'              => 90,
                    'y'              => 215,
                    'width'          => 1100,
                    'height'         => 465,
                    'text'           => "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !",
                    'font'           => 'Cormorant Garamond',
                    'size'           => 50,
                    'bold'           => false,
                    'italic'         => false,
                    'color'          => '#ffffff',
                    'align'          => 'left',
                    'uppercase'      => false,
                    'letter_spacing' => 0,
                    'line_height'    => 1.335,
                ],
            ],
        ], $slides[0]);
        $this->assertSame(
            [1, 2, 3, 4, 5, 6,],
            MassSlide::query()->where('mass_id', $this->mass->id)->orderBy('position')->pluck('position')->all(),
        );
    }

    // Chaque diapositive garde sa source : élément, strophe, rang dans l'ordre de chant, page
    public function test_each_generated_slide_keeps_its_source(): void
    {
        $this->compose();

        $this->getJson($this->url('/slides'))->assertOk();

        $entrance = $this->part($this->mass, 'Chant d\'entrée')->id;
        $this->assertSame([
            [$entrance, "song:{$this->chorus->id}:1:1",],
            [$entrance, "song:{$this->verse1->id}:1:1",],
            [$entrance, "song:{$this->chorus->id}:2:1",],
            [$entrance, "song:{$this->verse2->id}:1:1",],
            [$this->part($this->mass, 'Kyrie')->id, 'song:'.$this->kyrieSection()->id.':1:1',],
            [$this->part($this->mass, 'Envoi')->id, 'song:'.$this->part($this->mass, 'Envoi')->massSong->song->sections->first()->id.':1:1',],
        ], $this->rows()->map(fn (MassSlide $slide) => [$slide->mass_part_id, $slide->source_key,])->all());
    }

    // Une messe sans rien à projeter n'a aucune diapositive ; ses chants, ajoutés ensuite, reçoivent les leurs
    public function test_an_empty_program_gives_no_slide_until_the_mass_has_songs(): void
    {
        $this->getJson($this->url('/slides'))->assertOk()->assertExactJson(['data' => [],]);

        $this->compose();

        $this->assertCount(6, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    // Une seconde ouverture relit les mêmes diapositives sans rien écrire
    public function test_a_second_opening_reads_the_same_slides_without_writing(): void
    {
        $this->compose();
        $first = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete)/i', $query->sql) && str_contains($query->sql, 'mass_slides')) {
                $writes[] = $query->sql;
            }
        });

        $second = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame($first, $second);
        $this->assertSame([], $writes);
        $this->assertSame(6, MassSlide::withTrashed()->count());
    }

    // Non retouchées, les diapositives suivent la messe seules : texte, strophes décochées, chants ajoutés, ordre du programme
    public function test_untouched_slides_follow_the_mass(): void
    {
        $this->compose();
        $before = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->verse1->update(['lyrics' => "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,\nSecourez-nous, ne tardez pas."]);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, true,], [$this->chorus, false,], [$this->verse2, true,],]);
        $this->assignSong($this->mass, 'Offertoire', $this->song('Ave Maria', [[SectionType::Verse, 'Ave Maria, gratia plena,',],]));
        $this->swapPositions('Kyrie', 'Envoi');
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([
            'CHANT D\'ENTRÉE · REFRAIN', 'CHANT D\'ENTRÉE · COUPLET 1', 'CHANT D\'ENTRÉE · COUPLET 2', 'ENVOI', 'OFFERTOIRE', 'KYRIE',
        ], $this->labels($after));
        $this->assertSame("Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,\nSecourez-nous, ne tardez pas.", $after[1]['objects'][1]['text']);
        // Même ligne pour une même source : le 2e refrain (décoché) est parti, les autres ont gardé leur UUID
        $this->assertSame($before[0]['uuid'], $after[0]['uuid']);
        $this->assertSame($before[1]['uuid'], $after[1]['uuid']);
        $this->assertSame($before[3]['uuid'], $after[2]['uuid']);
        $this->assertSame($before[4]['uuid'], $after[5]['uuid']);
        $this->assertSame(6, MassSlide::withTrashed()->count());
        $this->assertNull(MassSlide::withTrashed()->where('uuid', $before[2]['uuid'])->first());
        $this->assertSame([null, null, null, null, null, null,], array_column($after, 'status'));
    }

    // Retouchée, une diapositive n'est jamais changée sans la personne : « À mettre à jour » quand sa source change
    public function test_a_retouched_slide_waits_for_the_person_when_its_source_changes(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $retouched = $this->retouch($slides[1]['uuid']);

        $this->verse1->update(['lyrics' => "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas."]);
        $this->kyrieSection()->update(['lyrics' => "Kyrie eleison.\nChriste eleison."]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame('outdated', $after[1]['status']);
        $this->assertTrue($after[1]['retouched']);
        $this->assertSame($retouched, $after[1]['objects']);
        // La diapositive non retouchée a suivi
        $this->assertNull($after[4]['status']);
        $this->assertSame("Kyrie eleison.\nChriste eleison.", $after[4]['objects'][1]['text']);
    }

    // Retouchée, une diapositive dont la source ne change pas n'attend rien
    public function test_a_retouched_slide_waits_for_nothing_while_its_source_stays_the_same(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $retouched = $this->retouch($slides[0]['uuid']);
        $this->kyrieSection()->update(['lyrics' => 'Kyrie eleison.']);

        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertNull($after[0]['status']);
        $this->assertSame($retouched, $after[0]['objects']);
    }

    // « Mettre à jour » : le contenu repart du programme, retouches perdues, et la diapositive suit de nouveau la messe
    public function test_refresh_rebuilds_a_retouched_slide_from_the_program(): void
    {
        $this->compose();
        $uuid = $this->getJson($this->url('/slides'))->assertOk()->json('data.1.uuid');
        $this->retouch($uuid);
        $this->verse1->update(['lyrics' => 'Ah ! descendez, hâtez vos pas ;']);

        $slides = $this->postJson($this->url("/slides/{$uuid}/refresh"))->assertOk()->json('data');

        $this->assertSame($uuid, $slides[1]['uuid']);
        $this->assertFalse($slides[1]['retouched']);
        $this->assertNull($slides[1]['status']);
        $this->assertSame('Ah ! descendez, hâtez vos pas ;', $slides[1]['objects'][1]['text']);
        $this->assertSame('Chant d\'entrée · Couplet 1', $slides[1]['objects'][0]['text']);

        // Elle suit de nouveau la messe seule
        $this->verse1->update(['lyrics' => 'Ah ! désarmez votre courroux ;']);
        $this->assertSame('Ah ! désarmez votre courroux ;', $this->getJson($this->url('/slides'))->json('data.1.objects.1.text'));
    }

    // « Garder mes retouches » : le changement est pris en compte ; un changement suivant la remet « À mettre à jour »
    public function test_keep_my_retouches_takes_the_change_into_account(): void
    {
        $this->compose();
        $uuid = $this->getJson($this->url('/slides'))->assertOk()->json('data.1.uuid');
        $retouched = $this->retouch($uuid);
        $this->verse1->update(['lyrics' => 'Ah ! descendez, hâtez vos pas ;']);

        $slides = $this->postJson($this->url("/slides/{$uuid}/keep"))->assertOk()->json('data');

        $this->assertNull($slides[1]['status']);
        $this->assertTrue($slides[1]['retouched']);
        $this->assertSame($retouched, $slides[1]['objects']);
        $this->assertNull($this->getJson($this->url('/slides'))->json('data.1.status'));

        $this->verse1->update(['lyrics' => 'Ah ! désarmez votre courroux ;']);
        $this->assertSame('outdated', $this->getJson($this->url('/slides'))->json('data.1.status'));
    }

    // Retouchée puis retirée de la messe : elle reste à sa place, « Retirée de la messe » ; ses voisines non retouchées partent
    public function test_a_retouched_slide_removed_from_the_mass_stays_in_place(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->retouch($slides[1]['uuid']);

        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, false,], [$this->chorus, true,], [$this->verse2, false,],]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$slides[0]['uuid'], $slides[1]['uuid'], $slides[2]['uuid'], $slides[4]['uuid'], $slides[5]['uuid'],], array_column($after, 'uuid'));
        $this->assertSame([null, 'removed', null, null, null,], array_column($after, 'status'));
    }

    // Un élément retiré de la messe : ses diapositives non retouchées partent, la retouchée reste, « Retirée de la messe »
    public function test_a_removed_element_leaves_only_its_retouched_slides(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->retouch($slides[2]['uuid']);

        $this->deleteJson($this->url('/parts/'.$this->part($this->mass, 'Chant d\'entrée')->id))->assertOk();
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$slides[2]['uuid'], $slides[4]['uuid'], $slides[5]['uuid'],], array_column($after, 'uuid'));
        $this->assertSame(['removed', null, null,], array_column($after, 'status'));
        $this->assertNull($after[0]['part_id']);
    }

    // Décocher le 1er refrain ne fait pas passer les retouches du 2e sur une autre diapositive
    public function test_unchecking_the_first_chorus_keeps_the_retouches_of_the_second(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $retouched = $this->retouch($slides[2]['uuid']);

        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, false,], [$this->verse1, true,], [$this->chorus, true,], [$this->verse2, true,],]);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$slides[1]['uuid'], $slides[2]['uuid'], $slides[3]['uuid'],], array_slice(array_column($after, 'uuid'), 0, 3));
        $this->assertSame($retouched, $after[1]['objects']);
        $this->assertNull($after[1]['status']);
    }

    // « Garder » une diapositive retirée de la messe : elle devient une diapositive ajoutée, que la messe ne touche plus
    public function test_keep_turns_a_removed_slide_into_an_added_slide(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $retouched = $this->retouch($slides[1]['uuid']);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, false,], [$this->chorus, true,], [$this->verse2, true,],]);
        $this->getJson($this->url('/slides'))->assertOk();

        $after = $this->postJson($this->url("/slides/{$slides[1]['uuid']}/keep"))->assertOk()->json('data');

        $this->assertSame($slides[1]['uuid'], $after[1]['uuid']);
        $this->assertSame(['origin' => 'added', 'part_id' => null, 'retouched' => false, 'status' => null,], [
            'origin'    => $after[1]['origin'],
            'part_id'   => $after[1]['part_id'],
            'retouched' => $after[1]['retouched'],
            'status'    => $after[1]['status'],
        ]);
        $this->assertSame($retouched, $after[1]['objects']);

        // Le couplet coché de nouveau reçoit une nouvelle diapositive ; celle qui a été gardée ne bouge pas
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, true,], [$this->chorus, true,], [$this->verse2, true,],]);
        $again = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->assertCount(7, $again);
        $this->assertSame([$slides[0]['uuid'], $slides[1]['uuid'],], array_column(array_slice($again, 0, 2), 'uuid'));
        $this->assertSame('generated', $again[2]['origin']);
        $this->assertSame('Chant d\'entrée · Couplet 1', $again[2]['objects'][0]['text']);
    }

    // « Garder » sans rien en attente ne change rien
    public function test_keep_without_anything_pending_changes_nothing(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->postJson($this->url("/slides/{$slides[0]['uuid']}/keep"))->assertOk()->assertJsonPath('data', $slides);
    }

    // Supprimée, une diapositive générée ne revient pas seule tant que sa source est dans la messe
    public function test_a_deleted_generated_slide_does_not_come_back(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $after = $this->deleteJson($this->url("/slides/{$slides[4]['uuid']}"))->assertOk()->json('data');

        $this->assertSame([$slides[0]['uuid'], $slides[1]['uuid'], $slides[2]['uuid'], $slides[3]['uuid'], $slides[5]['uuid'],], array_column($after, 'uuid'));
        $this->kyrieSection()->update(['lyrics' => 'Kyrie eleison.']);
        $this->assertSame(array_column($after, 'uuid'), array_column($this->getJson($this->url('/slides'))->json('data'), 'uuid'));
        $this->assertSoftDeleted('mass_slides', ['uuid' => $slides[4]['uuid'],]);
    }

    // « Supprimer » une diapositive retirée de la messe ; la corbeille qui ne bloque plus rien se vide à l'ouverture suivante
    public function test_delete_a_removed_slide_then_the_trash_is_emptied_at_the_next_opening(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->retouch($slides[1]['uuid']);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, false,], [$this->chorus, true,], [$this->verse2, true,],]);
        $this->getJson($this->url('/slides'))->assertOk();

        $after = $this->deleteJson($this->url("/slides/{$slides[1]['uuid']}"))->assertOk()->json('data');

        $this->assertNotContains($slides[1]['uuid'], array_column($after, 'uuid'));
        $this->assertSoftDeleted('mass_slides', ['uuid' => $slides[1]['uuid'],]);
        $this->getJson($this->url('/slides'))->assertOk();
        $this->assertDatabaseMissing('mass_slides', ['uuid' => $slides[1]['uuid'],]);
    }

    // Ajoutée à la main, une diapositive n'est jamais touchée et reste derrière la diapositive qu'elle suit
    public function test_an_added_slide_stays_behind_the_slide_it_follows(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $added = $this->addSlideAfter($slides[4]['uuid']);

        $this->swapPositions('Kyrie', 'Envoi');
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame([$slides[5]['uuid'], $slides[4]['uuid'], $added->uuid,], array_column(array_slice($after, 4), 'uuid'));
        $this->assertSame(['origin' => 'added', 'status' => null,], ['origin' => $after[6]['origin'], 'status' => $after[6]['status'],]);
        $this->assertSame($added->objects, $after[6]['objects']);

        // La diapositive qu'elle suivait disparaît : elle reste où elle est, derrière la précédente
        $this->deleteJson($this->url('/parts/'.$this->part($this->mass, 'Kyrie')->id.'/song'))->assertOk();
        $last = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->assertSame([$slides[5]['uuid'], $added->uuid,], array_column(array_slice($last, 4), 'uuid'));
    }

    // Une diapositive ajoutée avant la première diapositive du programme reste en tête
    public function test_an_added_slide_at_the_start_stays_first(): void
    {
        $this->compose();
        $this->getJson($this->url('/slides'))->assertOk();
        $added = $this->addSlideAfter(null);

        $this->swapPositions('Kyrie', 'Envoi');

        $this->assertSame($added->uuid, $this->getJson($this->url('/slides'))->json('data.0.uuid'));
    }

    // Déplacée à la main, une diapositive générée reste où on l'a mise, et son texte suit toujours la messe
    public function test_a_moved_slide_stays_where_it_was_put(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        // L'Envoi déplacé en tête
        $this->reorder([$slides[5]['uuid'], $slides[0]['uuid'], $slides[1]['uuid'], $slides[2]['uuid'], $slides[3]['uuid'], $slides[4]['uuid'],]);
        MassSlide::query()->where('uuid', $slides[5]['uuid'])->update(['moved' => true,]);

        $this->swapPositions('Kyrie', 'Envoi');
        $this->part($this->mass, 'Envoi')->massSong->song->sections->first()->update(['lyrics' => 'Alma Redemptoris Mater, quae pervia caeli']);
        $after = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame($slides[5]['uuid'], $after[0]['uuid']);
        $this->assertSame('Alma Redemptoris Mater, quae pervia caeli', $after[0]['objects'][1]['text']);
        $this->assertSame($slides[4]['uuid'], $after[5]['uuid']);
    }

    // « Réinitialiser les diapositives » : tout repart du programme
    public function test_reset_starts_again_from_the_program(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->retouch($slides[0]['uuid']);
        $this->deleteJson($this->url("/slides/{$slides[4]['uuid']}"))->assertOk();
        $this->addSlideAfter($slides[1]['uuid']);

        $after = $this->postJson($this->url('/slides/reset'))->assertOk()->json('data');

        $this->assertCount(6, $after);
        $this->assertSame(['generated',], array_values(array_unique(array_column($after, 'origin'))));
        $this->assertSame([false,], array_values(array_unique(array_column($after, 'retouched'))));
        $this->assertSame('KYRIE', mb_strtoupper($after[4]['objects'][0]['text']));
        $this->assertSame(6, MassSlide::withTrashed()->count());
        $this->assertSame([], array_intersect(array_column($after, 'uuid'), array_column($slides, 'uuid')));
    }

    // « Mettre à jour » ne vaut que pour une diapositive dont la source est encore dans la messe
    public function test_refresh_refuses_added_and_removed_slides(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $added = $this->addSlideAfter($slides[0]['uuid']);
        $this->retouch($slides[1]['uuid']);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, false,], [$this->chorus, true,], [$this->verse2, true,],]);

        $this->postJson($this->url("/slides/{$added->uuid}/refresh"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slide' => 'Cette diapositive a été ajoutée à la main : elle n\'a rien à mettre à jour.']);
        $this->postJson($this->url("/slides/{$slides[1]['uuid']}/refresh"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slide' => 'Cette diapositive a été retirée de la messe : elle ne peut plus être mise à jour.']);
    }

    // Les objets générés tiennent dans la diapositive, jusqu'à la plus petite taille des paroles
    public function test_generated_objects_stay_within_the_slide(): void
    {
        $this->venez = $this->song('Litanie', [[SectionType::Verse, implode("\n", array_map(fn (int $line) => "Ligne {$line}", range(1, 8))),],]);
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venez);

        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');

        $this->assertSame(32, $slides[0]['objects'][1]['size']);
        foreach ($slides as $slide) {
            foreach ($slide['objects'] as $object) {
                $this->assertTrue(SlideTemplate::fits($object), json_encode($object));
            }
        }
        $this->assertFalse(SlideTemplate::fits(['x' => 1200, 'y' => 0, 'width' => 100, 'height' => 10,]));
        $this->assertFalse(SlideTemplate::fits(['x' => 0, 'y' => -1, 'width' => 100, 'height' => 10,]));
        $this->assertFalse(SlideTemplate::fits(['x' => 0, 'y' => 0, 'width' => 0, 'height' => 10,]));
        $this->assertFalse(SlideTemplate::fits(['x' => '0', 'y' => 0, 'width' => 10, 'height' => 10,]));
        $this->assertTrue(SlideTemplate::fits(['x' => 0, 'y' => 0, 'width' => 1280, 'height' => 720,]));
    }

    // La copie d'une messe n'emporte pas ses diapositives ; la suppression d'une messe les retire
    public function test_slides_are_neither_copied_nor_kept_after_the_mass(): void
    {
        $this->compose();
        $this->getJson($this->url('/slides'))->assertOk();

        $copy = $this->postJson($this->url('/duplicate'), [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated()->json('data');

        $this->assertSame(0, MassSlide::query()->where('mass_id', $copy['id'])->count());
        $this->assertCount(6, $this->getJson("/api/masses/{$copy['uuid']}/slides")->assertOk()->json('data'));

        $this->deleteJson($this->url(''))->assertNoContent();
        $this->assertSame(0, MassSlide::withTrashed()->where('mass_id', $this->mass->id)->count());
    }

    // Droit « modifier les messes », comme la composition : les trois rôles l'ont au départ
    #[DataProvider('roles')]
    public function test_every_role_with_the_right_opens_the_slides(RoleName $role): void
    {
        $this->compose();
        Sanctum::actingAs($this->userWithRole($role));

        $this->getJson($this->url('/slides'))->assertOk()->assertJsonCount(6, 'data');
    }

    public static function roles(): array
    {
        return [
            'admin'  => [RoleName::Admin,],
            'bureau' => [RoleName::Bureau,],
            'membre' => [RoleName::Member,],
        ];
    }

    // Sans le droit, chaque route répond 403, avant tout 404 ; rien n'est généré
    public function test_without_the_right_every_route_is_forbidden_before_not_found(): void
    {
        $this->compose();
        Role::findByName(RoleName::Member->value, 'web')->revokePermissionTo(PermissionName::EditMasses->value);
        Sanctum::actingAs($this->member->fresh());

        $this->getJson($this->url('/slides'))->assertForbidden();
        $this->postJson($this->url('/slides/reset'))->assertForbidden();
        $this->putJson($this->url('/slides/'.self::UNKNOWN_UUID), ['objects' => [],])->assertForbidden();
        $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID.'/refresh'))->assertForbidden();
        $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID.'/keep'))->assertForbidden();
        $this->deleteJson($this->url('/slides/'.self::UNKNOWN_UUID))->assertForbidden();
        // Ajout, déplacement et remise (KAN-126)
        $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [],])->assertForbidden();
        $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID.'/move'), ['after' => null,])->assertForbidden();
        $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID.'/restore'), ['after' => null,])->assertForbidden();
        // Images des diapositives (KAN-127)
        $this->postJson($this->url('/slide-images'))->assertForbidden();
        $this->getJson($this->url('/slide-images/'.self::UNKNOWN_UUID))->assertForbidden();
        $this->getJson('/api/masses/'.self::UNKNOWN_UUID.'/slides')->assertForbidden();
        $this->postJson('/api/masses/'.self::UNKNOWN_UUID.'/slide-images')->assertForbidden();
        $this->assertSame(0, MassSlide::withTrashed()->count());
    }

    // Compte sans rôle ou en attente : 403 ; invité : 401
    public function test_an_account_without_role_or_pending_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->url('/slides'))->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson($this->url('/slides'))->assertForbidden();
    }

    public function test_a_guest_is_refused(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson($this->url('/slides'))->assertUnauthorized();
    }

    // Messe inconnue, diapositive inconnue, d'une autre messe ou en corbeille : 404
    public function test_unknown_mass_or_slide_is_not_found(): void
    {
        $this->compose();
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $other = $this->createMass($this->member, '2026-12-06');
        $this->assignSong($other, 'Kyrie', $this->song('Kyrie XVII', [[SectionType::Verse, 'Kyrie eleison.',],]));
        $foreign = $this->getJson("/api/masses/{$other->uuid}/slides")->assertOk()->json('data.0.uuid');
        $this->deleteJson($this->url("/slides/{$slides[0]['uuid']}"))->assertOk();

        $this->getJson('/api/masses/'.self::UNKNOWN_UUID.'/slides')->assertNotFound();
        $this->postJson('/api/masses/'.self::UNKNOWN_UUID.'/slides/reset')->assertNotFound();
        $this->postJson($this->url('/slides/'.self::UNKNOWN_UUID.'/refresh'))->assertNotFound();
        $this->postJson($this->url("/slides/{$foreign}/keep"))->assertNotFound();
        $this->deleteJson($this->url("/slides/{$slides[0]['uuid']}"))->assertNotFound();
        $this->postJson($this->url('/slides/not-a-uuid/refresh'))->assertNotFound();
        // UUID en majuscules : la même diapositive
        $this->postJson($this->url('/slides/'.strtoupper($slides[1]['uuid']).'/keep'))->assertOk();
    }

    // Deux mises à jour des diapositives d'une messe passent l'une après l'autre : la messe est verrouillée
    public function test_the_mass_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $this->compose();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->getJson($this->url('/slides'))->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'),
        ));
    }

    // Une source n'a qu'une diapositive, en corbeille comprise
    public function test_a_source_has_a_single_slide(): void
    {
        $this->compose();
        $slide = $this->getJson($this->url('/slides'))->assertOk()->json('data.0');
        $row = MassSlide::query()->where('uuid', $slide['uuid'])->firstOrFail();

        $this->expectException(UniqueConstraintViolationException::class);
        MassSlide::create([
            'mass_id'      => $this->mass->id,
            'position'     => 99,
            'origin'       => MassSlideOrigin::Generated,
            'mass_part_id' => $row->mass_part_id,
            'source_key'   => $row->source_key,
            'objects'      => [],
        ]);
    }

    // Chant d'entrée « Venez, divin Messie » (refrain, couplet 1, refrain, couplet 2), Kyrie et Envoi d'une seule strophe : six
    // diapositives
    private function compose(): void
    {
        $this->venez = $this->song('Venez, divin Messie', [
            [SectionType::Chorus, "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !",],
            [SectionType::Verse, "Ah ! descendez, hâtez vos pas ;\nSauvez les hommes du trépas,",],
            [SectionType::Verse, "Ah ! désarmez votre courroux ;\nNous soupirons à vos genoux,",],
        ]);
        [$this->chorus, $this->verse1, $this->verse2] = $this->venez->sections->all();
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venez);
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$this->chorus, true,], [$this->verse1, true,], [$this->chorus, true,], [$this->verse2, true,],]);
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

    private function kyrieSection(): SongSection
    {
        return $this->part($this->mass, 'Kyrie')->massSong->song->sections->first();
    }

    // Une retouche faite à la main (l'éditeur viendra avec KAN-125) : texte des paroles changé, diapositive marquée retouchée
    private function retouch(string $uuid): array
    {
        $slide = MassSlide::query()->where('uuid', $uuid)->firstOrFail();
        $objects = $slide->objects;
        $objects[1]['text'] = 'Retouché à la main';
        $objects[1]['size'] = 44;
        $slide->update(['objects' => $objects, 'retouched' => true,]);

        return $objects;
    }

    // Une diapositive ajoutée à la main (KAN-126) juste après `$after` (en tête sans elle)
    private function addSlideAfter(?string $after): MassSlide
    {
        $slides = MassSlide::query()->where('mass_id', $this->mass->id)->orderBy('position')->get();
        $index = $after === null ? 0 : $slides->search(fn (MassSlide $slide) => $slide->uuid === $after) + 1;
        $added = MassSlide::create([
            'mass_id'  => $this->mass->id,
            'position' => 0,
            'origin'   => MassSlideOrigin::Added,
            'objects'  => [['id' => 'note', 'type' => 'text', 'x' => 90, 'y' => 300, 'width' => 1100, 'height' => 100, 'text' => 'Annonce',],],
        ]);
        $uuids = $slides->pluck('uuid')->all();
        array_splice($uuids, $index, 0, [$added->uuid,]);
        $this->reorder($uuids);

        return $added->fresh();
    }

    /**
     * @param  list<string>  $uuids
     */
    private function reorder(array $uuids): void
    {
        foreach ($uuids as $index => $uuid) {
            MassSlide::query()->where('uuid', $uuid)->update(['position' => $index + 1,]);
        }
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

    /**
     * @param  list<array<string, mixed>>  $slides
     * @return list<string>
     */
    private function labels(array $slides): array
    {
        return array_map(fn (array $slide) => mb_strtoupper($slide['objects'][0]['text']), $slides);
    }

    private function url(string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}{$suffix}";
    }
}
