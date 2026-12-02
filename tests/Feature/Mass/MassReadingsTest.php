<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\ChoirSetting;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

// Lectures du jour (KAN-109) : POST /api/masses/{mass}/readings, à la création et à la duplication ; copiées de l'AELF dans
// les éléments qui les reçoivent (1re lecture, Psaume, 2e lecture, Acclamation, Évangile), et lues par le programme public
// (référence et titre seulement)
class MassReadingsTest extends TestCase
{
    use AelfPayloads;
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        Sanctum::actingAs($this->member);
        config(['kantica.aelf.enabled' => true,]);
    }

    // Chaque élément reçoit la référence, le titre et le texte nettoyé de sa lecture ; le psaume porte son refrain en titre,
    // l'acclamation le verset de l'Évangile. Les autres éléments ne changent pas
    public function test_the_readings_fill_the_reading_elements(): void
    {
        $mass = $this->sundayMass();
        Http::fake([self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),]);

        $this->postJson($this->url($mass))->assertOk()->assertJsonPath('data.parts.3.reference', 'Is 40, 1-5');

        $this->assertReading($mass, '1re lecture', 'Is 40, 1-5', '« Titre de la première lecture »', "Lecture du livre du prophète Isaïe\n\nPremière ligne,\ndeuxième ligne.\n\nSecond paragraphe ?");
        $this->assertReading($mass, 'Psaume', 'Ps 84 (85), 9ab.10', "Refrain du psaume,\nsur deux lignes.", "Strophe une,\nsuite.\n\nStrophe deux.");
        $this->assertReading($mass, '2e lecture', '2 P 3, 8-14', '« Titre de la deuxième lecture »', "Lecture de la deuxième lettre de saint Pierre apôtre\n\nTexte de la deuxième lecture.");
        $this->assertReading($mass, 'Acclamation', 'cf. Lc 3, 4.6', null, "Alléluia. Alléluia.\nVerset de l’acclamation.\nAlléluia.");
        $this->assertReading($mass, 'Évangile', 'Mc 1, 1-8', '« Titre de l’Évangile »', "Évangile de Jésus Christ selon saint Marc\n\nTexte de l’Évangile.");
        $this->assertTrue($this->part($mass, 'Acclamation')->allows_text);
        $this->assertNull($this->part($mass, 'Kyrie')->reference);
        $this->assertNull($this->part($mass, 'Credo')->text);
    }

    // Un jour sans 2e lecture : l'élément qui l'attendait est vidé, même s'il portait une lecture d'avant
    public function test_a_day_without_second_reading_empties_its_element(): void
    {
        $mass = $this->sundayMass();
        $this->part($mass, '2e lecture')->update(['reference' => 'Ancienne', 'text' => 'Ancien texte',]);
        $readings = array_values(array_filter($this->sundayReadings(), fn (array $reading) => $reading['type'] !== 'lecture_2'));
        Http::fake([self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload([], [['nom' => 'Messe du jour', 'lectures' => $readings,],])),]);

        $this->postJson($this->url($mass))->assertOk();

        $this->assertReading($mass, '2e lecture', null, null, null);
        $this->assertSame('Is 40, 1-5', $this->part($mass, '1re lecture')->reference);
    }

    // Une nouvelle récupération remplace les lectures ; la même date et le même calendrier ne rappellent pas l'AELF (cache)
    public function test_a_new_fetch_replaces_the_readings(): void
    {
        $mass = $this->sundayMass();
        Http::fake([
            self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),
            self::AELF.'2026-12-13/afrique' => Http::response($this->aelfPayload([], [['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(' (bis)'),],])),
        ]);

        $this->postJson($this->url($mass))->assertOk();
        $this->part($mass, '1re lecture')->update(['text' => 'Texte saisi à la main',]);
        $this->postJson($this->url($mass))->assertOk();
        $this->assertStringStartsWith('Lecture du livre', $this->part($mass, '1re lecture')->text);
        Http::assertSentCount(1);

        $mass->update(['date' => '2026-12-13',]);
        $this->postJson($this->url($mass))->assertOk();
        $this->assertSame('Is 40, 1-5 (bis)', $this->part($mass, '1re lecture')->reference);
        Http::assertSentCount(2);

        // Le cache garde le jour lu (nom et lectures nettoyées), pas la réponse brute de l'AELF (revue de la PR)
        $cached = Cache::get('aelf:jour:afrique:2026-12-06');
        $this->assertSame(['name', 'readings',], array_keys($cached));
        $this->assertSame('Is 40, 1-5', $cached['readings']['lecture_1']['reference']);
    }

    // La date de la messe change pendant l'appel à l'AELF (une modification arrivée entre-temps) : rien n'est écrit, plutôt
    // que les lectures d'un autre jour ; un nouvel essai prend la nouvelle date (revue de la PR)
    public function test_nothing_is_written_when_the_date_changes_during_the_call(): void
    {
        $mass = $this->sundayMass();
        Http::fake(function ($request) use ($mass) {
            if (str_ends_with($request->url(), '/2026-12-06/afrique')) {
                DB::table('masses')->where('id', $mass->id)->update(['date' => '2026-12-13',]);

                return Http::response($this->aelfPayload());
            }

            return Http::response($this->aelfPayload([], [['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(' (bis)'),],]));
        });

        $this->postJson($this->url($mass))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['readings' => 'La date de la messe a changé pendant la récupération des lectures : réessayez.',]);
        $this->assertReading($mass, '1re lecture', null, null, null);

        $this->postJson($this->url($mass))->assertOk();
        $this->assertSame('Is 40, 1-5 (bis)', $this->part($mass, '1re lecture')->reference);
    }

    // 30 appels par minute et par compte, en tout, pour les routes qui appellent l'AELF (compteur commun) : après 30
    // récupérations, la récupération, la création, la duplication et le jour liturgique reçoivent un 429 (revue de la PR)
    public function test_the_calls_to_the_aelf_are_limited_together(): void
    {
        $mass = $this->sundayMass();
        Http::fake([self::AELF.'*' => Http::response($this->aelfPayload()),]);

        for ($call = 1; $call <= 30; $call++) {
            $this->postJson($this->url($mass))->assertOk();
        }

        $this->postJson($this->url($mass))->assertStatus(429);
        $this->postJson('/api/masses', ['date' => '2026-12-13', 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',])->assertStatus(429);
        $this->postJson("/api/masses/{$mass->uuid}/duplicate", ['date' => '2026-12-13', 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',])->assertStatus(429);
        $this->getJson('/api/liturgical-days/2026-12-06')->assertStatus(429);
        $this->assertSame(1, Mass::count());
        Http::assertSentCount(1);
    }

    // Changer la date d'une messe qui a ses lectures : celles du nouveau jour les remplacent ; un changement qui garde le même
    // jour ne rappelle pas l'AELF ; sans réponse de l'AELF, les lectures de l'ancien jour sont vidées plutôt que montrées
    // (revue de la PR)
    public function test_changing_the_day_replaces_the_readings(): void
    {
        $mass = $this->sundayMass();
        Http::fake([
            self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),
            self::AELF.'2026-12-13/afrique' => Http::response($this->aelfPayload([], [['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(' (bis)'),],])),
            self::AELF.'2026-12-20/afrique' => Http::response('Erreur', 502),
        ]);
        $this->postJson($this->url($mass))->assertOk();
        $update = fn (string $date, string $name) => $this->putJson("/api/masses/{$mass->uuid}", ['date' => $date, 'liturgical_name' => $name, 'prayer_cycle' => 'B',]);

        $update('2026-12-13', '3e dimanche de l\'Avent')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-13')
            ->assertJsonPath('meta.readings', 'fetched');
        $this->assertSame('Is 40, 1-5 (bis)', $this->part($mass, '1re lecture')->reference);

        $update('2026-12-13', 'Gaudete')->assertOk()->assertJsonMissingPath('meta.readings');
        Http::assertSentCount(2);

        $update('2026-12-20', '4e dimanche de l\'Avent')->assertOk()->assertJsonPath('meta.readings', 'unavailable');
        $this->assertReading($mass, '1re lecture', null, null, null);
        $this->assertReading($mass, 'Évangile', null, null, null);
    }

    // Une erreur inattendue pendant la récupération (réponse qui fait échouer la lecture, base) ne fait pas échouer la
    // création : la messe existe, l'erreur est journalisée, `meta.readings` vaut `unavailable` (revue de la PR)
    public function test_an_unexpected_error_does_not_fail_the_creation(): void
    {
        Exceptions::fake();
        Http::fake(fn () => throw new RuntimeException('Erreur inattendue'));

        $this->postJson('/api/masses', ['date' => '2026-12-06', 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',])
            ->assertCreated()
            ->assertJsonPath('meta.readings', 'unavailable');

        $this->assertSame(1, Mass::count());
        Exceptions::assertReported(RuntimeException::class);
    }

    // Un jour sans lecture n'est pas gardé en cache : publiées ensuite par l'AELF, les lectures arrivent au nouvel essai
    // (revue de la PR)
    public function test_a_day_without_readings_is_not_cached(): void
    {
        $mass = $this->sundayMass();
        Http::fakeSequence(self::AELF.'2026-12-06/afrique')
            ->push($this->aelfPayload([], []))
            ->push($this->aelfPayload());

        $this->postJson($this->url($mass))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['readings' => 'L\'AELF ne donne pas de lectures pour ce jour.',]);
        $this->postJson($this->url($mass))->assertOk();

        $this->assertSame('Is 40, 1-5', $this->part($mass, '1re lecture')->reference);
        Http::assertSentCount(2);
    }

    // Une messe dominicale du samedi prend les lectures du dimanche ; une messe du samedi qui ne l'est pas, celles du samedi
    public function test_a_sunday_mass_on_saturday_takes_the_sunday_readings(): void
    {
        Http::fake([self::AELF.'*' => Http::response($this->aelfPayload()),]);
        $evening = $this->sundayMass('2026-12-05');
        $evening->update(['is_sunday_mass' => true,]);

        $this->postJson($this->url($evening))->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messes/2026-12-06/afrique'));

        $morning = $this->sundayMass('2026-12-05');
        $morning->update(['is_sunday_mass' => false,]);
        $this->postJson($this->url($morning))->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messes/2026-12-05/afrique'));
    }

    // Le calendrier est celui de la chorale (« Réglages des messes »)
    public function test_the_choir_calendar_is_used(): void
    {
        ChoirSetting::query()->create(['key' => 'aelf_zone', 'value' => 'france',]);
        Http::fake([self::AELF.'2026-12-06/france' => Http::response($this->aelfPayload()),]);

        $this->postJson($this->url($this->sundayMass()))->assertOk();
    }

    // Plusieurs messes ce jour-là (Noël, Pâques) : la messe du jour
    public function test_the_mass_of_the_day_is_chosen_among_several(): void
    {
        $mass = $this->sundayMass();
        Http::fake([self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload([], [
            ['nom' => 'Messe de la nuit', 'lectures' => $this->sundayReadings(' (nuit)'),],
            ['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(' (jour)'),],
        ])),]);

        $this->postJson($this->url($mass))->assertOk();

        $this->assertSame('Is 40, 1-5 (jour)', $this->part($mass, '1re lecture')->reference);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failures(): array
    {
        return [
            'erreur 500'        => ['status',],
            'réponse illisible' => ['html',],
            'délai dépassé'     => ['timeout',],
        ];
    }

    // L'AELF qui ne répond pas : 503 avec son code, rien ne change. Pendant la minute qui suit, elle n'est plus appelée
    // (coupe-circuit, revue de la PR) ; l'échec n'est pas gardé en cache, l'essai suivant réussit
    #[DataProvider('failures')]
    public function test_aelf_down_gives_a_503_and_changes_nothing(string $failure): void
    {
        $mass = $this->sundayMass();
        Http::fakeSequence(self::AELF.'*')
            ->pushResponse(match ($failure) {
                'status'  => Http::response('Erreur', 500),
                'html'    => Http::response('<html>Maintenance</html>', 200),
                'timeout' => Http::failedConnection('Délai dépassé'),
            })
            ->push($this->aelfPayload());

        $this->postJson($this->url($mass))
            ->assertStatus(503)
            ->assertJsonPath('code', 'AELF_UNAVAILABLE')
            ->assertJsonPath('message', 'L\'AELF ne répond pas pour l\'instant : réessayez dans un moment.');
        $this->assertNull($this->part($mass, '1re lecture')->reference);

        $this->postJson($this->url($mass))->assertStatus(503)->assertJsonPath('code', 'AELF_UNAVAILABLE');
        $this->getJson('/api/liturgical-days/2026-12-06')->assertStatus(503);
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->postJson($this->url($mass))->assertOk();
        $this->assertSame('Is 40, 1-5', $this->part($mass, '1re lecture')->reference);
        Http::assertSentCount(2);
    }

    public function test_aelf_turned_off_gives_a_503(): void
    {
        $mass = $this->sundayMass();
        config(['kantica.aelf.enabled' => false,]);
        Http::fake();

        $this->postJson($this->url($mass))->assertStatus(503)->assertJsonPath('code', 'AELF_UNAVAILABLE');
        Http::assertNothingSent();
    }

    // Un jour sans lecture (samedi saint) : 422
    public function test_a_day_without_readings_gives_a_422(): void
    {
        Http::fake([self::AELF.'*' => Http::response($this->aelfPayload([], [['nom' => 'Le Samedi saint, l\'Église demeure auprès du tombeau', 'lectures' => [],],])),]);

        $this->postJson($this->url($this->sundayMass()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['readings' => 'L\'AELF ne donne pas de lectures pour ce jour.',]);
    }

    // Une messe sans élément qui reçoive une lecture : 422, sans appeler l'AELF
    public function test_a_mass_without_reading_elements_gives_a_422(): void
    {
        $mass = $this->sundayMass();
        MassPart::query()->where('mass_id', $mass->id)->whereNotNull('reading')->delete();
        Http::fake();

        $this->postJson($this->url($mass))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['readings' => 'Cette messe n\'a aucun élément qui reçoive les lectures du jour (1re lecture, Psaume, 2e lecture, Acclamation, Évangile).',]);
        Http::assertNothingSent();
    }

    // La création récupère les lectures ; si l'AELF ne répond pas, la messe se crée quand même et `meta.readings` le dit
    public function test_the_creation_fetches_the_readings(): void
    {
        Http::fakeSequence(self::AELF.'*')->push($this->aelfPayload())->push('Erreur', 500);

        $this->postJson('/api/masses', $this->massPayload())
            ->assertCreated()
            ->assertJsonPath('meta.readings', 'fetched')
            ->assertJsonPath('data.parts.3.reference', 'Is 40, 1-5');

        $this->postJson('/api/masses', $this->massPayload('2026-12-13'))
            ->assertCreated()
            ->assertJsonPath('meta.readings', 'unavailable')
            ->assertJsonPath('data.parts.3.reference', null);
        $this->assertSame(2, Mass::count());
    }

    // La copie ne reprend pas les lectures de la source : les siennes, pour sa date
    public function test_the_copy_fetches_its_own_readings(): void
    {
        Http::fake([
            self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),
            self::AELF.'2026-12-13/afrique' => Http::response('Erreur', 500),
            self::AELF.'2026-12-20/afrique' => Http::response($this->aelfPayload([], [['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(' (4e)'),],])),
        ]);
        $source = $this->postJson('/api/masses', $this->massPayload())->json('data');

        $this->postJson("/api/masses/{$source['uuid']}/duplicate", $this->massPayload('2026-12-13'))
            ->assertCreated()
            ->assertJsonPath('meta.readings', 'unavailable')
            ->assertJsonPath('data.parts.3.reference', null)
            ->assertJsonPath('data.parts.3.text', null);
        // Après un échec, l'AELF n'est plus appelée pendant une minute (coupe-circuit)
        $this->travel(61)->seconds();
        $this->postJson("/api/masses/{$source['uuid']}/duplicate", $this->massPayload('2026-12-20'))
            ->assertCreated()
            ->assertJsonPath('meta.readings', 'fetched')
            ->assertJsonPath('data.parts.3.reference', 'Is 40, 1-5 (4e)');
    }

    // Le programme public montre la référence et le titre de chaque lecture, à sa place, jamais son texte
    public function test_the_public_program_shows_the_reference_and_title_only(): void
    {
        $mass = $this->sundayMass();
        Http::fake([self::AELF.'*' => Http::response($this->aelfPayload()),]);
        $this->postJson($this->url($mass))->assertOk();
        DB::table('masses')->where('id', $mass->id)->update(['status' => 'ready',]);

        $parts = $this->getJson("/api/public/masses/{$mass->uuid}")->assertOk()->json('data.parts');

        $this->assertSame(['1re lecture', 'Psaume', '2e lecture', 'Acclamation', 'Évangile',], array_column($parts, 'name'));
        $this->assertSame('Ps 84 (85), 9ab.10', $parts[1]['reference']);
        $this->assertSame("Refrain du psaume,\nsur deux lignes.", $parts[1]['reading_title']);
        $this->assertSame(['id', 'name', 'kind', 'title', 'author', 'sections', 'reference', 'reading_title', 'text',], array_keys($parts[0]));
        // Le texte d'une lecture reste aux membres
        $this->assertSame([null,], array_values(array_unique(array_column($parts, 'text'))));
    }

    #[DataProvider('roles')]
    public function test_every_role_fetches_the_readings(RoleName $role): void
    {
        $mass = $this->sundayMass();
        Http::fake([self::AELF.'*' => Http::response($this->aelfPayload()),]);
        Sanctum::actingAs($this->userWithRole($role));

        $this->postJson($this->url($mass))->assertOk();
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

    public function test_an_account_without_role_a_guest_or_an_unknown_mass(): void
    {
        $mass = $this->sundayMass();
        Http::fake();

        $this->postJson('/api/masses/01a237d3-e691-7b4f-829c-e9da003efc93/readings')->assertNotFound();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($this->url($mass))->assertForbidden();
        $this->postJson('/api/masses/01a237d3-e691-7b4f-829c-e9da003efc93/readings')->assertForbidden();
        Http::assertNothingSent();
    }

    // Messe dominicale (21 éléments, 2e lecture comprise), créée sans appeler l'AELF : chaque test simule ensuite sa réponse
    private function sundayMass(string $date = '2026-12-06'): Mass
    {
        config(['kantica.aelf.enabled' => false,]);
        $mass = $this->createMass($this->member, $date);
        config(['kantica.aelf.enabled' => true,]);
        $mass->update(['is_sunday_mass' => true,]);

        return $mass;
    }

    /**
     * @return array<string, string>
     */
    private function massPayload(string $date = '2026-12-06'): array
    {
        return ['date' => $date, 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',];
    }

    private function url(Mass $mass): string
    {
        return "/api/masses/{$mass->uuid}/readings";
    }

    private function assertReading(Mass $mass, string $label, ?string $reference, ?string $title, ?string $text): void
    {
        $part = $this->part($mass, $label);

        $this->assertSame($reference, $part->reference, $label);
        $this->assertSame($title, $part->title, $label);
        $this->assertSame($text, $part->text, $label);
    }
}
