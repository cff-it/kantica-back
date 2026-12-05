<?php

namespace Tests\Feature\Member;

use App\Enums\DatePrecision;
use App\Enums\RoleName;
use App\Enums\SacramentType;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Firstname;
use App\Models\User;
use App\Models\UserEmergencyContact;
use App\Models\UserEngagement;
use App\Models\UserProfile;
use App\Models\UserSacrament;
use App\Models\VoiceGroup;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\BuildsMemberRecords;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\Feature\Member\Concerns\FindsVoiceTypes;
use Tests\TestCase;

class UpdateMemberProfileTest extends TestCase
{
    use BuildsMemberRecords, CreatesMembers, FindsVoiceTypes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
    }

    public function test_a_secretary_updates_the_profile_of_a_member(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())
            ->assertOk()
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.profile', $this->expectedRecord($member->mail))
            ->assertJsonPath('data.firstnames.0.first_name', 'Hantaniaina');

        $this->assertSame('Razafy', $member->refresh()->last_name);
        $this->assertDatabaseHas('firstnames', [
            'user_id'    => $member->id,
            'first_name' => 'Hantaniaina',
            'default'    => true,
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $member->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'B')->value('id'),
            'voice_id'       => $this->voiceTypeId('B', 'Baryton'),
            'phone'          => '032 98 765 43',
        ]);
        $this->assertSame(1, UserProfile::where('user_id', $member->id)->count());
        $this->assertSame(1, Firstname::where('user_id', $member->id)->count());
    }

    public function test_an_admin_updates_the_profile_of_a_member(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $this->assertSame('Razafy', $member->refresh()->last_name);
    }

    public function test_each_word_of_the_first_name_is_stored_as_a_first_name_like_on_the_own_profile(): void
    {
        $member = $this->member('Rakotoarisoa', 'Hanta Rasoa', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'first_name' => 'Fanja  Marie Soa',])
            ->assertOk();

        // Les anciens prénoms sont remplacés, un mot = une ligne, le premier est le prénom par défaut, sans ligne vide
        $firstnames = Firstname::where('user_id', $member->id)->orderBy('order')->get();
        $this->assertSame(['Fanja', 'Marie', 'Soa',], $firstnames->pluck('first_name')->all());
        $this->assertSame([0, 1, 2,], $firstnames->pluck('order')->all());
        $this->assertSame([true, false, false,], $firstnames->pluck('default')->all());
    }

    public function test_a_secretary_can_change_the_voice_of_a_validated_member(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'voice' => null,])
            ->assertOk()
            ->assertJsonPath('data.profile.voice_group', 'B')
            ->assertJsonPath('data.profile.voice', null);

        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $member->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'B')->value('id'),
            'voice_id'       => null,
        ]);
    }

    public function test_the_profile_is_created_when_the_member_has_none_yet(): void
    {
        $member = $this->member('Rakoto', 'Jean', null, UserStatus::Pending);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())
            ->assertOk()
            ->assertJsonPath('data.profile.completed', true);

        $this->assertSame(1, UserProfile::where('user_id', $member->id)->count());
    }

    public function test_the_account_itself_is_left_untouched(): void
    {
        $member = $this->member('Rakoto', 'Jean', 'S', UserStatus::Pending);
        $mail = $member->mail;
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", [
            ...$this->recordPayload(),
            'mail'         => 'autre@exemple.com',
            'contact_mail' => 'autre@exemple.com',
            'status'       => 'active',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.profile.contact_mail', $mail);

        $member->refresh();
        $this->assertSame($mail, $member->mail);
        $this->assertSame(UserStatus::Pending, $member->status);
        $this->assertTrue($member->hasRole(RoleName::Member->value));
    }

    public function test_only_the_targeted_member_is_modified(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $other = $this->member('Andriamihaja', 'Feno', 'S');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $this->assertSame('Andriamihaja', $other->refresh()->last_name);
        $this->assertDatabaseHas('firstnames', ['user_id' => $other->id, 'first_name' => 'Feno',]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $other->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'S')->value('id'),
        ]);
    }

    public function test_the_member_reads_the_modified_data_on_their_own_profile(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        Sanctum::actingAs($member->refresh());

        $this->getJson('/api/me/profile')
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Razafy')
            ->assertJsonPath('data.voice_group', 'B')
            ->assertJsonPath('data.phone', '032 98 765 43');
    }

    public function test_the_identity_pupitre_and_voice_type_are_validated(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        // Fiche aux valeurs vides : seuls le nom et le prénom sont exigés (les clés absentes : voir plus bas)
        $this->putJson("/api/members/{$member->uuid}", $this->emptyRecordPayload('', ''))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['last_name', 'first_name',])
            ->assertJsonMissingValidationErrors(['voice_group', 'phone', 'voice', 'contact_mail',]);

        $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'voice_group' => 'X', 'voice' => null,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice_group' => 'Le pupitre doit être S, A, T ou B.',]);

        // « Lyrique » existe en soprano et en ténor, pas chez les basses ; « B1 » est une ancienne voix précise retirée
        foreach (['Lyrique', 'B1', 'baryton',] as $voice) {
            $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'voice' => $voice,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['voice' => 'Ce type de voix n\'existe pas dans le pupitre choisi.',]);
        }

        $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'voice' => ['Baryton',],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice' => 'Le type de voix doit être un texte.',]);

        $this->putJson("/api/members/{$member->uuid}", [...$this->recordPayload(), 'phone' => str_repeat('0', 31),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone',]);

        $this->assertSame('Rasoanaivo', $member->refresh()->last_name);
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $member->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'A')->value('id'),
        ]);
    }

    public function test_a_member_cannot_update_a_profile_through_this_endpoint(): void
    {
        $other = $this->member('Rasoanaivo', 'Hanta', 'A');
        $me = $this->member('Rabe', 'Soa', 'S');
        Sanctum::actingAs($me);

        $this->putJson("/api/members/{$other->uuid}", $this->recordPayload())->assertForbidden();
        $this->putJson("/api/members/{$me->uuid}", $this->recordPayload())->assertForbidden();

        $this->assertSame('Rasoanaivo', $other->refresh()->last_name);
        $this->assertSame('Rabe', $me->refresh()->last_name);
    }

    public function test_a_member_gets_a_403_even_for_an_unknown_identifier(): void
    {
        Sanctum::actingAs($this->member('Rabe', 'Soa', 'S'));

        $this->putJson('/api/members/00000000-0000-4000-8000-000000000000', $this->recordPayload())->assertForbidden();
    }

    public function test_an_unknown_member_returns_404_for_a_secretary(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/members/00000000-0000-4000-8000-000000000000', $this->recordPayload())->assertNotFound();
        $this->putJson('/api/members/abc', $this->recordPayload())->assertNotFound();
    }

    public function test_a_guest_cannot_update_a_profile(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertUnauthorized();

        $this->assertSame('Rasoanaivo', $member->refresh()->last_name);
    }

    public function test_a_pending_secretary_cannot_update_a_profile(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Bureau->value);
        Sanctum::actingAs($pending);

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->assertSame('Rasoanaivo', $member->refresh()->last_name);
    }

    public function test_the_whole_record_is_written_in_the_existing_tables_with_the_date_precisions(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $profile = UserProfile::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('1998-03-12', $profile->birth_date->toDateString());
        $this->assertSame('Antananarivo', $profile->birth_place);
        $this->assertSame('Lot IVB 12 Faravohitra, Antananarivo', $profile->address);
        $this->assertSame('Hanta Rasoa', $profile->social_pseudo);
        $this->assertSame('1234 Faravohitra', $profile->region_registration_number);

        // Le jour et le mois inconnus valent « 1 » : la précision dit ce qui est réellement connu
        $engagement = UserEngagement::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('2019-09-01', $engagement->adhesion_date->toDateString());
        $this->assertSame(DatePrecision::Month, $engagement->adhesion_date_precision);
        $this->assertSame('2020-12-08', $engagement->engagement_date->toDateString());
        $this->assertSame(DatePrecision::Day, $engagement->engagement_date_precision);
        $this->assertSame('Ecar Faravohitra', $engagement->engagement_place);

        $sacraments = UserSacrament::where('user_id', $member->id)->get()->keyBy(fn (UserSacrament $s) => $s->type->value);
        $this->assertSame(['baptism', 'confirmation', 'first_communion',], $sacraments->keys()->sort()->values()->all());
        $this->assertSame('1998-05-01', $sacraments['baptism']->date->toDateString());
        $this->assertSame(DatePrecision::Month, $sacraments['baptism']->date_precision);
        $this->assertSame('2008-01-01', $sacraments['first_communion']->date->toDateString());
        $this->assertSame(DatePrecision::Year, $sacraments['first_communion']->date_precision);
        $this->assertSame('2012-08-15', $sacraments['confirmation']->date->toDateString());
        $this->assertSame(DatePrecision::Day, $sacraments['confirmation']->date_precision);
        $this->assertSame('Cathédrale Andohalo', $sacraments['confirmation']->place);

        $contacts = UserEmergencyContact::where('user_id', $member->id)->get();
        $this->assertCount(1, $contacts);
        $this->assertSame('RASOANAIVO Papa, RASOANAIVO Maman', $contacts[0]->contact_name);
        $this->assertSame('034 00 000 02 / 033 00 000 03', $contacts[0]->contact_phone);
        $this->assertSame('Parents', $contacts[0]->relationship);
    }

    public function test_dates_are_accepted_in_every_documented_form(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'birth_date'      => '1998-03-12',
            'adhesion_date'   => '2019-09',
            'engagement_date' => '8 décembre 2020',
            // Une année seule peut arriver comme nombre JSON
            'baptism'         => ['date' => 1998, 'place' => 'Ecar Faravohitra',],
            'first_communion' => ['date' => '05.2008', 'place' => 'Ecar Faravohitra',],
            'confirmation'    => ['date' => '15 août 2012', 'place' => 'Cathédrale Andohalo',],
        ]))
            ->assertOk()
            ->assertJsonPath('data.profile.birth_date', '1998-03-12')
            ->assertJsonPath('data.profile.adhesion_date', '2019-09')
            ->assertJsonPath('data.profile.engagement_date', '2020-12-08')
            ->assertJsonPath('data.profile.baptism.date', '1998')
            ->assertJsonPath('data.profile.first_communion.date', '2008-05')
            ->assertJsonPath('data.profile.confirmation.date', '2012-08-15');
    }

    public function test_saving_twice_updates_the_same_rows(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'adhesion_date'     => '2018',
            'baptism'           => ['date' => '1998', 'place' => 'Ambohimanarina',],
            'emergency_contact' => ['relationships' => ['Famille', 'Ami(e) proche',], 'name' => 'Rabe Jean', 'phone' => '034 11 111 11',],
        ]))
            ->assertOk()
            ->assertJsonPath('data.profile.adhesion_date', '2018')
            ->assertJsonPath('data.profile.baptism', ['date' => '1998', 'place' => 'Ambohimanarina',])
            ->assertJsonPath('data.profile.emergency_contact.relationships', ['Famille', 'Ami(e) proche',]);

        $this->assertSame(1, UserEngagement::where('user_id', $member->id)->count());
        $this->assertSame(3, UserSacrament::where('user_id', $member->id)->count());
        $this->assertSame(1, UserEmergencyContact::where('user_id', $member->id)->count());
        $this->assertSame('Famille, Ami(e) proche', UserEmergencyContact::where('user_id', $member->id)->value('relationship'));
    }

    public function test_the_marriage_is_stored_then_removed_when_its_block_is_empty_or_missing(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $marriage = ['spouse' => 'Rabe Jean, membre de la CFF', 'date' => '2022', 'place' => 'Ecar Faravohitra',];
        $marriages = fn () => UserSacrament::where('user_id', $member->id)->where('type', SacramentType::Marriage);

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['marriage' => $marriage,]))
            ->assertOk()
            ->assertJsonPath('data.profile.marriage', $marriage);
        $this->assertSame(DatePrecision::Year, $marriages()->firstOrFail()->date_precision);

        // Bloc vide : plus de mariage
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())
            ->assertOk()
            ->assertJsonPath('data.profile.marriage', ['spouse' => null, 'date' => null, 'place' => null,]);
        $this->assertSame(0, $marriages()->count());

        // Bloc absent : idem, et les trois autres sacrements restent
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['marriage' => $marriage,]))->assertOk();
        $this->putJson("/api/members/{$member->uuid}", Arr::except($this->recordPayload(), 'marriage'))->assertOk();
        $this->assertSame(0, $marriages()->count());
        $this->assertSame(3, UserSacrament::where('user_id', $member->id)->count());
    }

    public function test_updating_the_marriage_keeps_the_spouse_member_flag_that_is_not_on_the_form(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        UserSacrament::create([
            'user_id'          => $member->id,
            'type'             => SacramentType::Marriage,
            'spouse_name'      => 'Rabe Jean',
            'spouse_is_member' => true,
        ]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'marriage' => ['spouse' => 'Rabe Jean', 'date' => '12/06/2022', 'place' => 'Ecar Faravohitra',],
        ]))->assertOk();

        $marriage = UserSacrament::where('user_id', $member->id)->where('type', SacramentType::Marriage)->firstOrFail();
        $this->assertTrue($marriage->spouse_is_member);
        $this->assertSame('2022-06-12', $marriage->date->toDateString());
    }

    public function test_the_emergency_contact_is_a_single_row_whose_identity_is_kept(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $first = UserEmergencyContact::create([
            'user_id'       => $member->id,
            'contact_name'  => 'Ancien',
            'contact_phone' => '000',
            'relationship'  => 'Famille',
        ]);
        UserEmergencyContact::create(['user_id' => $member->id, 'contact_name' => 'Autre', 'contact_phone' => '111',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'emergency_contact' => ['relationships' => ['Parents', 'Famille', 'Parents',], 'name' => 'Nouveau', 'phone' => '034 00 000 02',],
        ]))
            ->assertOk()
            ->assertJsonPath('data.profile.emergency_contact', [
                'relationships' => ['Parents', 'Famille',],
                'name'          => 'Nouveau',
                'phone'         => '034 00 000 02',
            ]);

        $contacts = UserEmergencyContact::where('user_id', $member->id)->get();
        $this->assertCount(1, $contacts);
        $this->assertSame($first->id, $contacts[0]->id);
        $this->assertSame($first->uuid, $contacts[0]->uuid);
        $this->assertSame('Parents, Famille', $contacts[0]->relationship);
    }

    public function test_optional_fields_can_be_left_out_and_are_then_cleared(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $minimal = Arr::except($this->recordPayload(), [
            'voice',
            'social_pseudo',
            'region_registration_number',
            'engagement_date',
            'engagement_place',
            'marriage',
        ]);

        $this->putJson("/api/members/{$member->uuid}", $minimal)
            ->assertOk()
            ->assertJsonPath('data.profile.social_pseudo', null)
            ->assertJsonPath('data.profile.region_registration_number', null)
            ->assertJsonPath('data.profile.engagement_date', null)
            ->assertJsonPath('data.profile.engagement_place', null)
            ->assertJsonPath('data.profile.adhesion_date', '2019-09');
    }

    public function test_the_voice_type_is_kept_when_its_key_is_absent_and_the_pupitre_is_unchanged(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $member->profile->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        // Même pupitre, sans clé `voice` (écran d'avant KAN-116) : Contralto reste
        $this->putJson("/api/members/{$member->uuid}", Arr::except($this->recordPayload(['voice_group' => 'A',]), 'voice'))
            ->assertOk()
            ->assertJsonPath('data.profile.voice_group', 'A')
            ->assertJsonPath('data.profile.voice', 'Contralto');

        // Autre pupitre, sans clé `voice` : Contralto ne ferait plus partie du pupitre, il est effacé
        $this->putJson("/api/members/{$member->uuid}", Arr::except($this->recordPayload(), 'voice'))
            ->assertOk()
            ->assertJsonPath('data.profile.voice_group', 'B')
            ->assertJsonPath('data.profile.voice', null);

        // Clé `voice` nulle : effacé même dans le même pupitre
        $member->profile()->update(['voice_id' => $this->voiceTypeId('B', 'Baryton'),]);
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['voice' => null,]))
            ->assertOk()
            ->assertJsonPath('data.profile.voice', null);
    }

    // « Lyrique » existe en soprano et en ténor : c'est celui du pupitre choisi
    public function test_a_type_name_shared_by_two_pupitres_is_the_one_of_the_chosen_pupitre(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['voice_group' => 'T', 'voice' => 'Lyrique',]))
            ->assertOk()
            ->assertJsonPath('data.profile.voice_group', 'T')
            ->assertJsonPath('data.profile.voice', 'Lyrique');

        $this->assertSame($this->voiceTypeId('T', 'Lyrique'), $member->profile()->value('voice_id'));
    }

    // Correction hors ticket du 5 décembre 2026 : seuls le nom et le prénom sont obligatoires, comme à l'ajout ; les autres
    // clés sont envoyées, à null
    public function test_only_the_last_name_and_the_first_name_are_required(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->putJson("/api/members/{$member->uuid}", $this->emptyRecordPayload('   ', ''))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'last_name'  => 'Le nom est obligatoire.',
                'first_name' => 'Le prénom est obligatoire.',
            ]);

        $this->assertSame(['last_name', 'first_name',], array_keys($response->json('errors')));
        $this->assertSame('Rasoanaivo', $member->refresh()->last_name);
    }

    public function test_a_record_emptied_down_to_the_names_is_saved_and_everything_else_is_cleared(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'marriage' => ['spouse' => 'Rabe', 'date' => '2015', 'place' => 'Ecar',],
        ]))->assertOk();

        $this->putJson("/api/members/{$member->uuid}", $this->emptyRecordPayload('Rasoanaivo', 'Hanta'))
            ->assertOk()
            ->assertJsonPath('data.profile', $this->emptyRecord('Rasoanaivo', 'Hanta', $member->mail));

        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $member->id,
            'voice_group_id' => null,
            'voice_id'       => null,
            'phone'          => null,
            'address'        => null,
        ]);
        $this->assertSame(1, UserProfile::where('user_id', $member->id)->count());
        $this->assertSame(0, UserSacrament::where('user_id', $member->id)->count());
        $this->assertSame(0, UserEmergencyContact::where('user_id', $member->id)->count());
    }

    // Revue de la PR : le PUT est complet, et une clé obligatoire jusqu'ici qu'un client oublie (écran d'avant la correction
    // encore en cache, client défaillant) effacerait sans le dire le pupitre, les sacrements ou le contact d'urgence. Elle est
    // refusée comme avant, et rien n'est écrit ; envoyée à null, elle efface (fiche vidée, test précédent)
    public function test_a_key_that_was_required_must_still_be_sent_and_its_absence_erases_nothing(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();
        $record = fn () => $this->getJson("/api/members/{$member->uuid}")->json('data.profile');
        $before = $record();
        $message = fn (string $label) => "Il manque {$label} : envoyez toute la fiche (null pour effacer une valeur).";

        // Le nom et le prénom seuls, comme à l'ajout : chaque clé manquante est citée
        $response = $this->putJson("/api/members/{$member->uuid}", ['last_name' => 'Rabe', 'first_name' => 'Nirina',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'voice_group'       => $message('le pupitre'),
                'phone'             => $message('le téléphone'),
                'birth_date'        => $message('la date de naissance'),
                'birth_place'       => $message('le lieu de naissance'),
                'address'           => $message('l\'adresse'),
                'adhesion_date'     => $message('la date d\'adhésion à la chorale'),
                'baptism'           => $message('le baptême'),
                'first_communion'   => $message('la première communion'),
                'confirmation'      => $message('la confirmation'),
                'emergency_contact' => $message('le contact en cas d\'urgence'),
            ]);
        $this->assertCount(10, $response->json('errors'));

        // Une seule clé absente, de la fiche ou d'un bloc envoyé : même refus. Sans type de voix : sans pupitre, il serait
        // refusé aussi
        $full = Arr::except($this->recordPayload(), 'voice');
        $keys = [
            'voice_group', 'phone', 'birth_date', 'birth_place', 'address', 'adhesion_date', 'baptism', 'first_communion',
            'confirmation', 'emergency_contact', 'baptism.date', 'baptism.place', 'first_communion.date',
            'first_communion.place', 'confirmation.date', 'confirmation.place', 'emergency_contact.relationships',
            'emergency_contact.name', 'emergency_contact.phone',
        ];

        foreach ($keys as $key) {
            $response = $this->putJson("/api/members/{$member->uuid}", Arr::except($full, $key))->assertUnprocessable();

            $this->assertSame([$key,], array_keys($response->json('errors')), $key);
        }

        $this->assertSame($message('la date du baptême'), $this->putJson(
            "/api/members/{$member->uuid}",
            Arr::except($full, 'baptism.date'),
        )->json('errors')['baptism.date'][0]);
        $this->assertSame($before, $record());
    }

    public function test_a_sacrament_or_an_emergency_contact_without_any_value_is_removed_and_a_partial_one_is_kept(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        // Bloc aux champs vides (comme l'envoie le formulaire) : la ligne est supprimée
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'baptism'           => ['date' => null, 'place' => '',],
            'emergency_contact' => ['relationships' => [], 'name' => null, 'phone' => '',],
        ]))
            ->assertOk()
            ->assertJsonPath('data.profile.baptism', ['date' => null, 'place' => null,])
            ->assertJsonPath('data.profile.first_communion', ['date' => '2008', 'place' => 'Ecar Faravohitra',])
            ->assertJsonPath('data.profile.emergency_contact', ['relationships' => [], 'name' => null, 'phone' => null,]);

        $this->assertSame(0, UserSacrament::where('user_id', $member->id)->where('type', SacramentType::Baptism)->count());
        $this->assertSame(2, UserSacrament::where('user_id', $member->id)->count());
        $this->assertSame(0, UserEmergencyContact::where('user_id', $member->id)->count());

        // Lieu sans date, date sans lieu, numéro sans nom ni lien : gardés tels quels
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'baptism'           => ['date' => null, 'place' => 'Ecar Faravohitra',],
            'confirmation'      => ['date' => '2012', 'place' => null,],
            'emergency_contact' => ['relationships' => [], 'name' => null, 'phone' => '034 00 000 02',],
        ]))
            ->assertOk()
            ->assertJsonPath('data.profile.baptism', ['date' => null, 'place' => 'Ecar Faravohitra',])
            ->assertJsonPath('data.profile.confirmation', ['date' => '2012', 'place' => null,])
            ->assertJsonPath('data.profile.emergency_contact', ['relationships' => [], 'name' => null, 'phone' => '034 00 000 02',]);

        $baptism = UserSacrament::where('user_id', $member->id)->where('type', SacramentType::Baptism)->firstOrFail();
        $this->assertNull($baptism->date);
        $this->assertSame(DatePrecision::Day, $baptism->date_precision);
        $contact = UserEmergencyContact::where('user_id', $member->id)->firstOrFail();
        $this->assertNull($contact->contact_name);
        $this->assertNull($contact->relationship);
    }

    public function test_the_pupitre_can_be_removed_with_its_voice_type(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $member->profile->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        // Sans clé `voice` ni pupitre : le type n'appartient plus à aucun pupitre, il part avec lui
        $this->putJson("/api/members/{$member->uuid}", Arr::except($this->recordPayload(['voice_group' => null,]), 'voice'))
            ->assertOk()
            ->assertJsonPath('data.profile.voice_group', null)
            ->assertJsonPath('data.profile.voice', null)
            ->assertJsonPath('data.profile.completed', true);

        $this->assertDatabaseHas('user_profiles', ['user_id' => $member->id, 'voice_group_id' => null, 'voice_id' => null,]);

        // Un type sans pupitre est refusé
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['voice_group' => '', 'voice' => 'Baryton',]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice' => 'Choisissez d\'abord le pupitre de ce type de voix.',]);
    }

    public function test_the_dates_are_validated(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $nextYear = (string) (now()->year + 1);

        // La date de naissance est complète ; les autres dates peuvent être au mois ou à l'année, jamais dans le futur
        $invalid = [
            ['birth_date', '2008', 'La date de naissance n\'est pas une date valide (jj/mm/aaaa).',],
            ['birth_date', '05/1998', 'La date de naissance n\'est pas une date valide (jj/mm/aaaa).',],
            ['birth_date', '31/02/1998', 'La date de naissance n\'est pas une date valide (jj/mm/aaaa).',],
            ['birth_date', '01/01/'.$nextYear, 'La date de naissance ne peut pas être dans le futur.',],
            ['adhesion_date', 'bientôt', 'La date d\'adhésion à la chorale n\'est pas une date valide (jj/mm/aaaa, mm/aaaa ou aaaa).',],
            ['adhesion_date', '13/2019', 'La date d\'adhésion à la chorale n\'est pas une date valide (jj/mm/aaaa, mm/aaaa ou aaaa).',],
            ['adhesion_date', $nextYear, 'La date d\'adhésion à la chorale ne peut pas être dans le futur.',],
            ['engagement_date', '1850', 'La date d\'engagement n\'est pas une date valide (jj/mm/aaaa, mm/aaaa ou aaaa).',],
        ];

        foreach ($invalid as [$field, $value, $message]) {
            $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([$field => $value,]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field => $message,]);
        }

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
            'baptism'         => ['date' => 'jamais', 'place' => 'Ecar Faravohitra',],
            'first_communion' => ['date' => $nextYear, 'place' => 'Ecar Faravohitra',],
            'marriage'        => ['spouse' => null, 'date' => '2/2/2/2', 'place' => null,],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baptism.date', 'first_communion.date', 'marriage.date',]);

        $this->assertSame(0, UserSacrament::where('user_id', $member->id)->count());
    }

    public function test_the_emergency_contact_relationships_are_validated(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        // [clé en erreur, liens envoyés] ; aucun lien est permis (le contact n'a plus de champ obligatoire)
        $invalid = [
            ['emergency_contact.relationships.0', ['Parents, Famille',],],
            ['emergency_contact.relationships.0', [str_repeat('a', 51),],],
            // Joints par une virgule, les liens doivent tenir dans la colonne (100 caractères)
            ['emergency_contact.relationships', [str_repeat('a', 40), str_repeat('b', 40), str_repeat('c', 40),],],
        ];

        foreach ($invalid as [$errorKey, $relationships]) {
            $this->putJson("/api/members/{$member->uuid}", $this->recordPayload([
                'emergency_contact' => ['relationships' => $relationships, 'name' => 'Rabe', 'phone' => '034 00 000 02',],
            ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$errorKey,]);
        }
    }

    public function test_the_picture_cannot_be_changed_through_this_endpoint(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        $member->profile->update(['picture_url' => 'https://exemple.com/photo.jpg',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload(['picture_url' => 'https://exemple.com/autre.jpg',]))
            ->assertOk()
            ->assertJsonPath('data.profile.picture_url', 'https://exemple.com/photo.jpg');
    }

    public function test_the_show_returns_what_the_update_wrote(): void
    {
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();

        $this->getJson("/api/members/{$member->uuid}")
            ->assertOk()
            ->assertJsonPath('data.profile', $this->expectedRecord($member->mail));
    }
}
