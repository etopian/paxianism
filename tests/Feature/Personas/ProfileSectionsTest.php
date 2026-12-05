<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Enums\UserRole;
use App\Livewire\Personas\Manage;
use App\Livewire\Profiles\Show;
use App\Models\User;
use App\Support\ProfileSections;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The profile SECTIONS: the tabs of the public profile that an
 * artist switches off.
 *
 * The list of the sections lives in `App\Support\ProfileSections`;
 * the profile page owns the routing. A test pins that the two
 * agree, so a section can never exist in one place only.
 */
class ProfileSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    private function artist(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Artist->value);

        return $user->refresh();
    }

    public function test_the_section_list_and_the_profile_tabs_agree(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        $tabSlugs = collect(Show::TABS)
            ->map(fn (array $def): ?string => $def['slug'])
            ->filter()
            ->values()
            ->all();

        $this->assertSame(ProfileSections::slugs(), $tabSlugs);
    }

    public function test_a_hidden_section_is_not_in_the_tab_bar(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['hidden_sections' => ['reposts']])->save();

        $this->actingAs(User::factory()->create())
            ->get(route('persona.show', $persona))
            ->assertOk()
            ->assertSee('data-tab="tracks"', false)
            ->assertDontSee('data-tab="reposts"', false);
    }

    public function test_a_hidden_section_falls_back_to_the_profile(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['hidden_sections' => ['reposts']])->save();

        // The address of the hidden section still resolves, but it
        // shows the profile itself.
        $this->actingAs(User::factory()->create())
            ->get(route('persona.show', ['persona' => $persona, 'tab' => 'reposts']))
            ->assertOk()
            ->assertSee('data-tab="all"', false);
    }

    public function test_hiding_the_tracks_takes_the_landing_tab_with_it(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['hidden_sections' => ['tracks']])->save();

        $this->actingAs(User::factory()->create())
            ->get(route('persona.show', $persona))
            ->assertOk()
            ->assertDontSee('data-tab="all"', false)
            ->assertDontSee('data-tab="tracks"', false)
            // The first visible section takes the landing's place.
            ->assertSee('data-tab="popular-tracks"', false);
    }

    public function test_every_section_can_be_switched_off(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['hidden_sections' => ProfileSections::slugs()])->save();

        $this->actingAs(User::factory()->create())
            ->get(route('persona.show', $persona))
            ->assertOk()
            ->assertSee('profile-no-sections', false);
    }

    public function test_the_manage_page_saves_the_sections(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->assertSet('hiddenSections', [])
            ->set('hiddenSections', ['reposts', 'events'])
            ->call('saveSections')
            ->assertHasNoErrors();

        $this->assertSame(['reposts', 'events'], $persona->fresh()->hiddenSectionSlugs());
    }

    public function test_the_manage_page_refuses_an_unknown_section(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->set('hiddenSections', ['not-a-section'])
            ->call('saveSections')
            ->assertHasErrors('hiddenSections.0');

        $this->assertSame([], $persona->fresh()->hiddenSectionSlugs());
    }

    public function test_an_account_without_the_permission_cannot_save_the_sections(): void
    {
        $owner = User::factory()->create();
        $owner->addRole(UserRole::Listener->value);
        $owner = $owner->refresh();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->set('hiddenSections', ['reposts'])
            ->call('saveSections')
            ->assertHasNoErrors();

        $this->assertSame([], $persona->fresh()->hiddenSectionSlugs());
    }

    public function test_the_settings_page_saves_the_sections_of_the_default_persona(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test('pages::settings.profile')
            ->assertSet('hiddenSections', [])
            ->set('hiddenSections', ['articles'])
            ->call('saveSections')
            ->assertHasNoErrors();

        $this->assertSame(['articles'], $persona->fresh()->hiddenSectionSlugs());
    }

    public function test_the_settings_page_offers_the_tab_to_an_account_with_the_permission(): void
    {
        $owner = $this->artist();

        $this->actingAs($owner)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('settings-profile-tab-sections', false)
            ->assertSee('settings-profile-sections', false);
    }

    public function test_the_settings_page_hides_the_tab_without_the_permission(): void
    {
        $owner = User::factory()->create();
        $owner->addRole(UserRole::Listener->value);

        $this->actingAs($owner->refresh())
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('settings-profile-tab-sections', false);
    }

    public function test_the_manage_page_offers_the_sections(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        $this->actingAs($owner)
            ->get(route('personas.manage', $persona))
            ->assertOk()
            ->assertSee('personas-manage-sections', false)
            ->assertSee('personas-manage-sections-reposts', false);
    }

    public function test_a_stale_section_slug_hides_nothing(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['hidden_sections' => ['a-section-that-no-longer-exists']])->save();

        $this->assertSame([], $persona->fresh()->hiddenSectionSlugs());
    }
}
