<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityModAction;
use App\Enums\CommunityRole;
use App\Livewire\Communities\Settings as CommunitySettings;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the community settings
 * page. Pins the per-action
 * permission check (admin-only),
 * the form contract (each toggle
 * is persisted to the settings
 * JSON), and the audit log row
 * written by the ModAction helper.
 */
class CommunitySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_page_renders_for_owner(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->assertSee('Settings')
            ->assertSee('c/'.$community->slug)
            ->assertSet('name', $community->name);
    }

    public function test_settings_page_403s_for_moderator(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $this->actingAs($mod);

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->assertForbidden();
    }

    public function test_settings_page_403s_for_guests(): void
    {
        $community = Community::factory()->create();

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->assertForbidden();
    }

    public function test_settings_save_persists_feature_toggles(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->set('name', 'New name')
            ->set('description', 'New description')
            ->set('allowVoting', false)
            ->set('commentMaxDepth', 3)
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $community->fresh();
        $this->assertSame('New name', $fresh->name);
        $this->assertSame('New description', $fresh->description);
        $this->assertFalse($fresh->allowVoting());
        $this->assertSame(3, $fresh->commentMaxDepth());
    }

    public function test_settings_save_validates_name_length(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        // The mount() call sets `$this->name`
        // to the existing community name,
        // which is the factory's fake()
        // sentence. The factory name is
        // already >3 chars, so the test
        // must set a too-short name AFTER
        // mount has run -- which is what
        // `set('name', 'ab')` does. The
        // validation should fire on save.
        $component = Livewire::test(CommunitySettings::class, ['community' => $community])
            ->set('name', 'ab')
            ->call('save');

        $component->assertHasErrors(['name']);
    }

    public function test_settings_save_validates_max_depth_range(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->set('commentMaxDepth', 100)
            ->call('save')
            ->assertHasErrors(['commentMaxDepth']);
    }

    public function test_settings_save_writes_a_mod_log_entry(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        Livewire::test(CommunitySettings::class, ['community' => $community])
            ->set('name', 'New name')
            ->call('save');

        $this->assertDatabaseHas('community_mod_logs', [
            'community_id' => $community->id,
            'actor_id' => $community->owner_id,
            'action' => CommunityModAction::UpdateSettings->value,
        ]);
    }
}
