<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The settings profile page manages the ACCOUNT only (name,
 * email). The public identity -- display name, bio, avatar,
 * banner -- belongs to personas and is edited on the persona
 * management page and the profile's edit modal.
 */
class SettingsProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_profile_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Account name')
            ->assertSee('personas', false);
    }

    public function test_settings_page_requires_auth(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_can_update_name_via_form(): void
    {
        $user = User::factory()->create(['name' => 'Old']);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'New Name')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_settings_page_does_not_offer_bio_or_avatar_fields(): void
    {
        // Those moved to the persona surfaces; the page must not
        // render inputs for them (a stale field would silently
        // fail its Livewire sync).
        $user = User::factory()->create();

        $this->actingAs($user);

        $html = $this->get(route('profile.edit'))->getContent();

        $this->assertStringNotContainsString('wire:model="bio"', $html);
        $this->assertStringNotContainsString('wire:model="avatar"', $html);
    }

    public function test_action_class_can_be_used_directly(): void
    {
        $user = User::factory()->create();

        $updated = (new UpdateProfile)->update($user, ['name' => 'Direct']);

        $this->assertSame('Direct', $updated->name);
        $this->assertSame($user->id, $updated->id);
    }
}
