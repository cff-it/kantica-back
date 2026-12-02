<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Déroulé complet du programme public (KAN-111, « suivre la messe ») : en une réponse, chaque élément avec ce qu'il faut
// afficher, selon son type ; un élément vide n'apparaît pas ; rien des membres
class PublicMassFollowTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private Mass $mass;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->member->update(['last_name' => 'Rakotomalala',]);
        $this->mass = $this->createMass($this->member);
    }

    public function test_each_kind_of_element_shows_what_it_needs(): void
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->createSong('Venez, divin Messie', [[SectionType::Chorus,], [SectionType::Verse,],]));
        $this->part($this->mass, '1re lecture')->update(['reference' => 'Is 40, 1-5', 'title' => '« Préparez le chemin »', 'text' => 'Texte de la lecture',]);
        $this->part($this->mass, 'Psaume')->update(['reference' => 'Ps 84', 'title' => 'Fais-nous voir ton amour', 'text' => 'Strophes du psaume',]);
        $this->part($this->mass, 'Credo')->update(['text' => 'Je crois en Dieu',]);
        $this->assignSong($this->mass, 'Prière universelle', $this->createSong('Ô Seigneur, écoute-nous', [[SectionType::Chorus,],]));
        $this->part($this->mass, 'Prière universelle')->update(['text' => 'Pour l\'Église.',]);
        Sanctum::actingAs($this->member);
        $this->postJson("/api/masses/{$this->mass->uuid}/parts", ['label' => 'Annonces', 'kind' => 'annonce', 'allows_song' => false, 'allows_text' => true,])->assertOk();
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$this->part($this->mass, 'Annonces')->id}", ['text' => 'Répétition jeudi.',])->assertOk();
        // Un animateur (KAN-26) : un membre nommé, qui ne doit pas apparaître
        Sanctum::actingAs($this->userWithRole(RoleName::Secretary));
        $this->putJson("/api/masses/{$this->mass->uuid}/animators", ['member_ids' => [$this->member->id,],])->assertOk();
        DB::table('masses')->where('id', $this->mass->id)->update(['status' => 'ready',]);
        $this->app['auth']->forgetGuards();

        $response = $this->getJson("/api/public/masses/{$this->mass->uuid}")->assertOk();
        $parts = collect($response->json('data.parts'))->keyBy('name');

        // Les éléments vides (Kyrie, Gloria…) et le Credo récité, sans chant, n'apparaissent pas
        $this->assertSame(['Chant d\'entrée', '1re lecture', 'Psaume', 'Prière universelle', 'Annonces',], $parts->keys()->all());
        $this->assertSame(['Refrain', 'Couplet 1',], array_column($parts['Chant d\'entrée']['sections'], 'label'));
        $this->assertSame(['kind' => 'lecture', 'reference' => 'Is 40, 1-5', 'reading_title' => '« Préparez le chemin »', 'text' => null,], collect($parts['1re lecture'])->only(['kind', 'reference', 'reading_title', 'text',])->all());
        $this->assertSame('Fais-nous voir ton amour', $parts['Psaume']['reading_title']);
        $this->assertNull($parts['Psaume']['text']);
        $this->assertSame('Ô Seigneur, écoute-nous', $parts['Prière universelle']['title']);
        $this->assertSame('Pour l\'Église.', $parts['Prière universelle']['text']);
        $this->assertSame(['kind' => 'annonce', 'title' => null, 'sections' => [], 'text' => 'Répétition jeudi.',], collect($parts['Annonces'])->only(['kind', 'title', 'sections', 'text',])->all());
        // Rien des membres
        $this->assertStringNotContainsString('Rakotomalala', $response->getContent());
        $this->assertSame(['date', 'time', 'liturgical_name', 'prayer_cycle', 'liturgical_season', 'parts',], array_keys($response->json('data')));
    }
}
