<?php

namespace Tests\Feature\Member;

use App\Enums\RoleName;
use App\Models\Firstname;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\VoiceGroup;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\FindsVoiceTypes;
use Tests\TestCase;

class UpdateOwnProfileTest extends TestCase
{
    use FindsVoiceTypes;
    use RefreshDatabase;

    private const string MAIL = 'hanta.rasoa@exemple.com';

    // Le type de voix n'est plus saisi par le membre (KAN-116) : nom, prénom, pupitre et téléphone
    private const array PAYLOAD = [
        'last_name'   => 'Rasoanaivo',
        'first_name'  => 'Hanta',
        'voice_group' => 'A',
        'phone'       => '034 12 345 67',
    ];

    // L'email de contact renvoyé est l'email du compte ; le type de voix est celui que le bureau a noté, aucun au départ
    private const array EXPECTED = [
        'last_name'    => 'Rasoanaivo',
        'first_name'   => 'Hanta',
        'voice_group'  => 'A',
        'voice'        => null,
        'phone'        => '034 12 345 67',
        'contact_mail' => self::MAIL,
        'completed'    => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([VoiceSeeder::class, RoleSeeder::class,]);
    }

    public function test_a_pending_member_can_create_their_profile(): void
    {
        $user = User::factory()->pending()->create(['mail' => self::MAIL, 'last_name' => null,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)
            ->assertOk()
            ->assertExactJson(['data' => self::EXPECTED,]);

        $this->assertSame('Rasoanaivo', $user->refresh()->last_name);
        $this->assertDatabaseHas('firstnames', [
            'user_id'    => $user->id,
            'first_name' => 'Hanta',
            'default'    => true,
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $user->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'A')->value('id'),
            'voice_id'       => null,
            'phone'          => '034 12 345 67',
        ]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function voiceTypesSentByTheMember(): array
    {
        return [
            'type of the pupitre'  => ['Contralto',],
            'type of another one'  => ['Baryton',],
            'former precise voice' => ['A2',],
            'unknown type'         => ['Mezzo',],
            'not a text'           => [['Contralto',],],
        ];
    }

    // Écran d'avant KAN-116 encore en cache : la clé `voice` est ignorée, sans erreur, quelle que soit sa valeur
    #[DataProvider('voiceTypesSentByTheMember')]
    public function test_a_voice_type_sent_by_the_member_is_ignored(mixed $voice): void
    {
        $user = User::factory()->pending()->create(['mail' => self::MAIL, 'last_name' => null,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice' => $voice,])
            ->assertOk()
            ->assertExactJson(['data' => self::EXPECTED,]);

        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'voice_id' => null,]);
    }

    public function test_a_contact_mail_sent_by_the_client_is_ignored(): void
    {
        $user = User::factory()->pending()->create(['mail' => self::MAIL,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'contact_mail' => 'autre@exemple.com',])
            ->assertOk()
            ->assertJsonPath('data.contact_mail', self::MAIL);

        $this->assertSame(self::MAIL, $user->refresh()->mail);
    }

    public function test_submitting_again_updates_the_existing_profile(): void
    {
        $user = User::factory()->pending()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();
        $this->putJson('/api/me/profile', [
            ...self::PAYLOAD,
            'first_name'  => 'Hantaniaina',
            'voice_group' => 'S',
        ])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Hantaniaina')
            ->assertJsonPath('data.voice_group', 'S')
            ->assertJsonPath('data.voice', null);

        $this->assertSame(1, UserProfile::where('user_id', $user->id)->count());
        $this->assertSame(1, Firstname::where('user_id', $user->id)->count());
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function composedFirstNames(): array
    {
        return [
            'single word'         => ['Hanta', ['Hanta',],],
            'two words'           => ['Hanta Rasoa', ['Hanta', 'Rasoa',],],
            'three words'         => ['Hanta Rasoa Mamy', ['Hanta', 'Rasoa', 'Mamy',],],
            'extra inner spaces'  => ['Hanta   Rasoa', ['Hanta', 'Rasoa',],],
            'hyphenated word'     => ['Jean-Pierre Marie', ['Jean-Pierre', 'Marie',],],
        ];
    }

    /**
     * @param  list<string>  $words
     */
    #[DataProvider('composedFirstNames')]
    public function test_each_word_of_the_first_name_is_a_row_of_firstnames(string $firstName, array $words): void
    {
        $user = User::factory()->pending()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'first_name' => $firstName,])
            ->assertOk()
            ->assertJsonPath('data.first_name', implode(' ', $words));

        $rows = Firstname::where('user_id', $user->id)->orderBy('order')->get();

        $this->assertSame($words, $rows->pluck('first_name')->all());
        $this->assertSame(array_keys($words), $rows->pluck('order')->all());
        $this->assertSame([$words[0],], $rows->where('default', true)->pluck('first_name')->values()->all());

        // Le formulaire pré-rempli retrouve le prénom complet, et /me liste chaque prénom
        $this->getJson('/api/me/profile')->assertJsonPath('data.first_name', implode(' ', $words));
        $this->getJson('/api/me')->assertJsonCount(count($words), 'data.firstnames');
    }

    public function test_saving_replaces_all_the_previous_first_names(): void
    {
        $user = User::factory()->pending()->create();
        Firstname::create(['user_id' => $user->id, 'first_name' => 'Ancien', 'order' => 0, 'default' => true,]);
        Firstname::create(['user_id' => $user->id, 'first_name' => 'Autre', 'order' => 1, 'default' => false,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'first_name' => 'Hanta Rasoa Mamy',])->assertOk();
        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'first_name' => 'Hanta Rasoa',])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Hanta Rasoa');

        $this->assertSame(
            ['Hanta', 'Rasoa',],
            Firstname::where('user_id', $user->id)->orderBy('order')->pluck('first_name')->all(),
        );
    }

    public function test_an_empty_profile_is_returned_before_the_first_submission(): void
    {
        Sanctum::actingAs(User::factory()->pending()->create(['mail' => self::MAIL, 'last_name' => null,]));

        $this->getJson('/api/me/profile')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'last_name'    => null,
                    'first_name'   => null,
                    'voice_group'  => null,
                    'voice'        => null,
                    'phone'        => null,
                    'contact_mail' => self::MAIL,
                    'completed'    => false,
                ],
            ]);
    }

    public function test_the_saved_profile_is_returned(): void
    {
        Sanctum::actingAs(User::factory()->pending()->create(['mail' => self::MAIL,]));

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();

        $this->getJson('/api/me/profile')
            ->assertOk()
            ->assertExactJson(['data' => self::EXPECTED,]);
    }

    public function test_me_returns_the_saved_profile(): void
    {
        $user = User::factory()->pending()->create(['mail' => self::MAIL,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.profile', self::EXPECTED)
            ->assertJsonPath('data.firstnames.0.first_name', 'Hanta');
    }

    public function test_me_returns_an_empty_profile_before_the_first_submission(): void
    {
        Sanctum::actingAs(User::factory()->pending()->create(['mail' => self::MAIL, 'last_name' => null,]));

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.profile.completed', false)
            ->assertJsonPath('data.profile.contact_mail', self::MAIL)
            ->assertJsonPath('data.firstnames', [])
            ->assertJsonMissingPath('data.voice');
    }

    public function test_an_invalid_voice_group_is_refused(): void
    {
        $user = User::factory()->pending()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice_group' => 'X',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice_group' => 'Le pupitre doit être S, A, T ou B.',]);

        $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id,]);
    }

    public function test_all_fields_are_required(): void
    {
        Sanctum::actingAs(User::factory()->pending()->create());

        $this->putJson('/api/me/profile', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['last_name', 'first_name', 'voice_group', 'phone',])
            ->assertJsonMissingValidationErrors(['voice', 'contact_mail',]);
    }

    public function test_only_the_current_user_profile_is_modified(): void
    {
        $other = User::factory()->create(['last_name' => 'Autre',]);
        $user = User::factory()->pending()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'user_id' => $other->id,])->assertOk();

        $this->assertSame('Autre', $other->refresh()->last_name);
        $this->assertDatabaseMissing('user_profiles', ['user_id' => $other->id,]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id,]);
    }

    public function test_an_unverified_account_can_fill_its_profile(): void
    {
        Sanctum::actingAs(User::factory()->pending()->unverified()->create());

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();
    }

    public function test_a_validated_member_can_update_their_profile_except_the_pupitre(): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();

        $this->putJson('/api/me/profile', [
            ...self::PAYLOAD,
            'last_name'  => 'Razafy',
            'first_name' => 'Hantaniaina',
            'phone'      => '032 98 765 43',
        ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ...self::EXPECTED,
                    'voice'      => 'Contralto',
                    'last_name'  => 'Razafy',
                    'first_name' => 'Hantaniaina',
                    'phone'      => '032 98 765 43',
                ],
            ]);

        $this->assertSame('Razafy', $user->refresh()->last_name);
        $this->assertDatabaseHas('firstnames', [
            'user_id'    => $user->id,
            'first_name' => 'Hantaniaina',
            'default'    => true,
        ]);
        // Le type de voix noté par le bureau reste : le pupitre n'a pas changé
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $user->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'A')->value('id'),
            'voice_id'       => $this->voiceTypeId('A', 'Contralto'),
            'phone'          => '032 98 765 43',
        ]);
        $this->assertSame(1, UserProfile::where('user_id', $user->id)->count());
        $this->assertSame(1, Firstname::where('user_id', $user->id)->count());
    }

    public function test_a_validated_member_can_resend_their_current_pupitre(): void
    {
        $this->actingAsValidatedMemberWithProfile();

        $this->putJson('/api/me/profile', self::PAYLOAD)
            ->assertOk()
            ->assertJsonPath('data.voice_group', 'A')
            ->assertJsonPath('data.voice', 'Contralto');
    }

    public function test_a_voice_type_sent_by_a_validated_member_does_not_change_theirs(): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice' => 'Alto',])
            ->assertOk()
            ->assertJsonPath('data.voice', 'Contralto');

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice' => null,])
            ->assertOk()
            ->assertJsonPath('data.voice', 'Contralto');

        $this->assertSame($this->voiceTypeId('A', 'Contralto'), $user->profile()->value('voice_id'));
    }

    public function test_the_pupitre_is_optional_for_a_validated_member_with_a_profile(): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();

        $this->putJson('/api/me/profile', [
            'last_name'  => 'Razafy',
            'first_name' => 'Hanta',
            'phone'      => '032 98 765 43',
        ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ...self::EXPECTED,
                    'voice'     => 'Contralto',
                    'last_name' => 'Razafy',
                    'phone'     => '032 98 765 43',
                ],
            ]);

        $this->assertSame('Razafy', $user->refresh()->last_name);
    }

    public function test_the_pupitre_stays_required_for_a_validated_member_without_profile(): void
    {
        Sanctum::actingAs(User::factory()->create(['last_name' => null,]));

        $this->putJson('/api/me/profile', Arr::except(self::PAYLOAD, ['voice_group',]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice_group' => 'Le pupitre est obligatoire.',]);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function pupitreChanges(): array
    {
        return [
            'soprano'                  => ['S', null,],
            'tenor'                    => ['T', null,],
            'bass with one of its types' => ['B', 'Baryton',],
        ];
    }

    #[DataProvider('pupitreChanges')]
    public function test_a_validated_member_cannot_change_their_pupitre(string $voiceGroup, ?string $voice): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();

        $this->putJson('/api/me/profile', [
            ...self::PAYLOAD,
            'last_name'   => 'Razafy',
            'voice_group' => $voiceGroup,
            'voice'       => $voice,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'voice_group' => 'Votre pupitre ne peut être modifié que par le bureau ou un administrateur.',
            ]);

        // Rien n'est enregistré : ni le pupitre, ni les autres champs de la même requête, et le type de voix reste
        $this->assertSame('Rasoanaivo', $user->refresh()->last_name);
        $this->getJson('/api/me/profile')->assertExactJson(['data' => [...self::EXPECTED, 'voice' => 'Contralto',],]);
    }

    public function test_a_validated_member_without_profile_can_set_their_pupitre_once(): void
    {
        $user = User::factory()->create(['mail' => self::MAIL, 'last_name' => null,]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)
            ->assertOk()
            ->assertJsonPath('data.voice_group', 'A');

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice_group' => 'S',])
            ->assertUnprocessable();
    }

    public function test_a_validated_bureau_member_cannot_change_their_own_pupitre(): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();
        $user->assignRole(RoleName::Bureau->value);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice_group' => 'S',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice_group',]);
    }

    // Le type de voix n'appartient qu'à l'ancien pupitre : il part avec lui, et celui qui est envoyé est ignoré
    public function test_an_admin_can_change_their_own_pupitre_which_removes_the_voice_type(): void
    {
        $user = $this->actingAsValidatedMemberWithProfile();
        $user->assignRole(RoleName::Admin->value);

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice_group' => 'S', 'voice' => 'Lyrique',])
            ->assertOk()
            ->assertJsonPath('data.voice_group', 'S')
            ->assertJsonPath('data.voice', null);

        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $user->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'S')->value('id'),
            'voice_id'       => null,
        ]);
    }

    public function test_a_pending_member_can_still_change_their_pupitre_which_removes_the_voice_type(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole(RoleName::Member->value);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();
        $user->profile()->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);

        // Même pupitre : le type noté par le bureau reste
        $this->putJson('/api/me/profile', self::PAYLOAD)
            ->assertOk()
            ->assertJsonPath('data.voice', 'Contralto');

        $this->putJson('/api/me/profile', [...self::PAYLOAD, 'voice_group' => 'B',])
            ->assertOk()
            ->assertJsonPath('data.voice_group', 'B')
            ->assertJsonPath('data.voice', null);

        $this->assertNull($user->profile()->value('voice_id'));
    }

    public function test_a_guest_cannot_access_the_profile(): void
    {
        $this->getJson('/api/me/profile')->assertUnauthorized();
        $this->putJson('/api/me/profile', self::PAYLOAD)->assertUnauthorized();
    }

    // Membre validé dont la fiche (pupitre A) a déjà été saisie, et dont le bureau a noté le type de voix (Contralto)
    private function actingAsValidatedMemberWithProfile(): User
    {
        $user = User::factory()->create(['mail' => self::MAIL,]);
        $user->assignRole(RoleName::Member->value);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', self::PAYLOAD)->assertOk();
        $user->profile()->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);

        return $user;
    }
}
