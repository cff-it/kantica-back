<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Programme et PPTX sur tous les éléments (KAN-112) : le refrain du psaume a sa diapositive, une annonce, une prière ou une
// antienne la sienne quand elle est cochée « Projeter », une lecture jamais ; l'aperçu dit pourquoi un élément n'est pas
// projeté
class MassProgramElementsTest extends TestCase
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
        Sanctum::actingAs($this->member);
    }

    // Le psaume sans chant : son refrain (titre de la lecture du jour, KAN-109) sur une diapositive « Psaume · Refrain »
    public function test_the_psalm_refrain_has_its_slide(): void
    {
        $this->part($this->mass, 'Psaume')->update(['reference' => 'Ps 84', 'title' => "Fais-nous voir, Seigneur, ton amour,\net donne-nous ton salut.", 'text' => 'Strophes',]);

        $response = $this->program();

        $this->assertSame(
            [['Psaume · Refrain', ['Fais-nous voir, Seigneur, ton amour,', 'et donne-nous ton salut.',],],],
            array_map(fn (array $slide) => [$slide['label'], $slide['lines'],], $response->json('data.slides')),
        );
        $psalm = $this->programPart($response->json('data.parts'), 'Psaume');
        $this->assertSame(1, $psalm['slides_count']);
        $this->assertNull($psalm['skip_reason']);
    }

    // Le psaume avec un chant : le chant, comme tout chant (pas le refrain de la lecture)
    public function test_a_sung_psalm_projects_its_song(): void
    {
        $this->part($this->mass, 'Psaume')->update(['title' => 'Refrain de l\'AELF',]);
        $this->assignSong($this->mass, 'Psaume', $this->createSong('Psaume 84', [[SectionType::Chorus,],]));

        $this->assertSame(['Psaume',], array_column($this->program()->json('data.slides'), 'label'));
    }

    // Une annonce : non cochée, aucune diapositive ; cochée, son texte sous son libellé ; cochée sans texte, la raison
    public function test_an_announcement_is_projected_when_checked(): void
    {
        $announcement = $this->addPart('Annonces', 'annonce', "Quête pour les pauvres.\nRépétition jeudi.");

        $this->assertSame('not_projected', $this->programPart($this->program()->json('data.parts'), 'Annonces')['skip_reason']);

        $this->putJson($this->partUrl($announcement, ''), ['projected' => true,])
            ->assertOk()
            ->assertJsonPath('data.parts.21.projected', true);
        $response = $this->program();
        $this->assertSame(
            [['Annonces', ['Quête pour les pauvres.', 'Répétition jeudi.',],],],
            array_map(fn (array $slide) => [$slide['label'], $slide['lines'],], $response->json('data.slides')),
        );
        $part = $this->programPart($response->json('data.parts'), 'Annonces');
        $this->assertSame(['kind' => 'annonce', 'projected' => true, 'slides_count' => 1,], ['kind' => $part['kind'], 'projected' => $part['projected'], 'slides_count' => $part['slides_count'],]);

        $this->putJson($this->partUrl($announcement, ''), ['text' => null,])->assertOk();
        $this->assertSame('no_text', $this->programPart($this->program()->json('data.parts'), 'Annonces')['skip_reason']);
    }

    // Une lecture n'est jamais projetée, même avec son texte
    public function test_a_reading_is_never_projected(): void
    {
        $this->part($this->mass, '1re lecture')->update(['reference' => 'Is 40', 'title' => 'Titre', 'text' => 'Texte',]);

        $reading = $this->programPart($this->program()->json('data.parts'), '1re lecture');

        $this->assertSame(0, $reading['slides_count']);
        $this->assertSame('reading', $reading['skip_reason']);
    }

    // La prière universelle chantée et cochée : son refrain, puis son texte
    public function test_a_prayer_with_a_song_projects_the_song_then_its_text(): void
    {
        $this->assignSong($this->mass, 'Prière universelle', $this->createSong('Ô Seigneur, écoute-nous', [[SectionType::Chorus,],]));
        $this->putJson($this->partUrl($this->part($this->mass, 'Prière universelle'), ''), ['text' => 'Pour l\'Église.', 'projected' => true,])->assertOk();

        $this->assertSame(
            ['Prière universelle', 'Prière universelle',],
            array_column($this->program()->json('data.slides'), 'label'),
        );
        $this->assertSame(['Ô Seigneur, écoute-nous : refrain 1', 'Pour l\'Église.',], array_map(fn (array $slide) => implode(' ', $slide['lines']), $this->program()->json('data.slides')));
    }

    // Une prière dont le chant n'a aucune strophe cochée : son texte coché « Projeter » est projeté quand même ; sans texte, la
    // raison est l'absence de texte, que la personne a demandé de projeter (revue de la PR)
    public function test_a_prayer_whose_song_has_no_section_projects_its_text(): void
    {
        $this->assignSong($this->mass, 'Prière universelle', $this->createSong('Ô Seigneur, écoute-nous', [[SectionType::Chorus,],]));
        $prayer = $this->part($this->mass, 'Prière universelle');
        DB::table('mass_song_sections')->where('mass_song_id', $prayer->massSong->id)->update(['selected' => false,]);
        $this->putJson($this->partUrl($prayer, ''), ['text' => 'Pour l\'Église.', 'projected' => true,])->assertOk();

        $response = $this->program();
        $this->assertSame(['Prière universelle',], array_column($response->json('data.slides'), 'label'));
        $this->assertSame(['Pour l\'Église.',], $response->json('data.slides.0.lines'));
        $this->assertSame(1, $this->programPart($response->json('data.parts'), 'Prière universelle')['slides_count']);

        $this->putJson($this->partUrl($prayer, ''), ['text' => null,])->assertOk();
        $this->assertSame('no_text', $this->programPart($this->program()->json('data.parts'), 'Prière universelle')['skip_reason']);

        $this->putJson($this->partUrl($prayer, ''), ['projected' => false,])->assertOk();
        $this->assertSame('no_section', $this->programPart($this->program()->json('data.parts'), 'Prière universelle')['skip_reason']);
    }

    // « Projeter » ne vaut que pour une annonce, une prière ou une antienne
    public function test_only_announcements_prayers_and_antiphons_are_projected_at_will(): void
    {
        $this->putJson($this->partUrl($this->part($this->mass, 'Kyrie'), ''), ['projected' => true,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['projected' => 'Seules une annonce, une prière ou une antienne se projettent au choix.',]);
        $this->putJson($this->partUrl($this->part($this->mass, '1re lecture'), ''), ['projected' => 'oui',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['projected' => '« Projeter » doit être coché ou non.',]);
        $this->assertFalse($this->part($this->mass, 'Kyrie')->projected);
    }

    // Le PPTX se génère pour une messe sans chant, avec une annonce cochée ; rien à projeter : 422
    public function test_the_pptx_is_generated_with_non_sung_elements(): void
    {
        $this->getJson("/api/masses/{$this->mass->uuid}/pptx")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mass' => 'Rien à projeter : choisissez un chant et une strophe à chanter, ou cochez « Projeter » sur une annonce ou une prière.',]);

        $announcement = $this->addPart('Annonces', 'annonce', 'Bonne fête à tous.');
        $this->putJson($this->partUrl($announcement, ''), ['projected' => true,])->assertOk();

        $this->get("/api/masses/{$this->mass->uuid}/pptx")
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.presentationml.presentation');
    }

    // Le programme public ne prend pas une annonce projetée pour un chant (ni titre ni paroles) ; il montre son texte (KAN-111)
    public function test_the_public_program_does_not_take_an_announcement_for_a_song(): void
    {
        $announcement = $this->addPart('Annonces', 'annonce', 'Bonne fête à tous.');
        $this->putJson($this->partUrl($announcement, ''), ['projected' => true,])->assertOk();
        DB::table('masses')->where('id', $this->mass->id)->update(['status' => 'ready',]);

        $this->getJson("/api/public/masses/{$this->mass->uuid}")
            ->assertOk()
            ->assertJsonCount(1, 'data.parts')
            ->assertJsonPath('data.parts.0.name', 'Annonces')
            ->assertJsonPath('data.parts.0.title', null)
            ->assertJsonPath('data.parts.0.sections', [])
            ->assertJsonPath('data.parts.0.text', 'Bonne fête à tous.');
    }

    // La copie d'une messe garde « Projeter »
    public function test_the_copy_keeps_the_projected_flag(): void
    {
        $announcement = $this->addPart('Annonces', 'annonce', 'Bonne fête à tous.');
        $this->putJson($this->partUrl($announcement, ''), ['projected' => true,])->assertOk();

        $this->postJson("/api/masses/{$this->mass->uuid}/duplicate", ['date' => '2026-12-06', 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',])
            ->assertCreated()
            ->assertJsonPath('data.parts.21.label', 'Annonces')
            ->assertJsonPath('data.parts.21.projected', true);
    }

    // Une messe d'avant la structure (KAN-21 : sept parties chantées) : son programme se lit et son PPTX se génère
    public function test_a_mass_from_before_the_structure_still_works(): void
    {
        $old = Mass::query()->create(['date' => '2026-11-22', 'liturgical_name' => 'Christ Roi',]);

        foreach (['Chant d\'entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion (chant 1)', 'Envoi',] as $position => $label) {
            DB::table('mass_parts')->insert([
                'uuid'        => (string) Str::uuid(),
                'mass_id'     => $old->id,
                'position'    => $position + 1,
                'label'       => $label,
                'kind'        => 'chant',
                'allows_song' => true,
                'allows_text' => false,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        $this->assignSong($old, 'Kyrie', $this->createSong('Kyrie XVII', [[SectionType::Verse,],]));

        $response = $this->getJson("/api/masses/{$old->uuid}/program")->assertOk()->assertJsonCount(7, 'data.parts');
        $this->assertSame(['Kyrie',], array_column($response->json('data.slides'), 'label'));
        $this->get("/api/masses/{$old->uuid}/pptx")->assertOk();
    }

    private function program(): TestResponse
    {
        return $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk();
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    private function programPart(array $parts, string $name): array
    {
        return collect($parts)->firstWhere('name', $name);
    }

    private function addPart(string $label, string $kind, string $text): MassPart
    {
        $this->postJson("/api/masses/{$this->mass->uuid}/parts", [
            'label' => $label, 'kind' => $kind, 'category_id' => null, 'allows_song' => false, 'allows_text' => true,
        ])->assertOk();
        $part = $this->part($this->mass, $label);
        $this->putJson($this->partUrl($part, ''), ['text' => $text,])->assertOk();

        return $part->fresh();
    }

    private function partUrl(MassPart $part, string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}/parts/{$part->id}{$suffix}";
    }
}
