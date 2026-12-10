<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Home\Index as HomeIndex;
use App\Livewire\Stream\Index as StreamIndex;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "promoted" flag on a track.
 *
 * A PROMOTED track is the one an administrator puts on the front
 * page the LOGGED-OUT visitors see. The signed-in feed keeps
 * showing the latest tracks.
 */
class TrackPromotionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The four roles and the seven permissions.
        $this->seed(LaratrustSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();

        $user->addRole(UserRole::Admin->value);

        return $user->refresh();
    }

    public function test_the_front_page_of_a_visitor_shows_only_the_promoted_tracks(): void
    {
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Featured One', 'is_promoted' => true]);
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One', 'is_promoted' => false]);

        Livewire::test(HomeIndex::class)
            ->assertSee('Featured One')
            ->assertDontSee('Ordinary One');
    }

    public function test_the_stream_shows_the_latest_tracks_promoted_or_not(): void
    {
        // The stream is the feed of the latest tracks -- the
        // curated list lives on the front page.
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Featured One', 'is_promoted' => true]);
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One', 'is_promoted' => false]);

        Livewire::test(StreamIndex::class)
            ->assertSee('Featured One')
            ->assertSee('Ordinary One');
    }

    public function test_a_visitor_does_not_see_a_private_promoted_track(): void
    {
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->private()->promoted()->create(['title' => 'Secret One']);

        Livewire::test(HomeIndex::class)
            ->assertDontSee('Secret One');
    }

    public function test_a_signed_in_user_sees_the_latest_tracks(): void
    {
        $uploader = User::factory()->create();
        $viewer = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One', 'is_promoted' => false]);
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Featured One', 'is_promoted' => true]);

        Livewire::actingAs($viewer)
            ->test(StreamIndex::class)
            ->assertSee('Ordinary One')
            ->assertSee('Featured One')
            ->assertSee('Latest tracks');
    }

    public function test_the_front_page_of_a_visitor_is_empty_without_promoted_tracks(): void
    {
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One']);

        Livewire::test(HomeIndex::class)
            ->assertSee('No featured tracks yet')
            ->assertDontSee('Ordinary One');
    }

    public function test_an_admin_sees_the_promote_button_on_the_card(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        Livewire::actingAs($admin)
            ->test(StreamIndex::class)
            ->assertSee('track-card-promote', escape: false);
    }

    public function test_a_regular_user_does_not_see_the_promote_button(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);

        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        Livewire::actingAs($listener->refresh())
            ->test(StreamIndex::class)
            ->assertDontSee('track-card-promote', escape: false);
    }

    public function test_a_guest_does_not_see_the_promote_button(): void
    {
        $uploader = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        Livewire::test(StreamIndex::class)
            ->assertDontSee('track-card-promote', escape: false);
    }

    public function test_an_admin_can_promote_a_track_from_the_card(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        $this->assertFalse($track->is_promoted);

        Livewire::actingAs($admin)
            ->test(StreamIndex::class)
            ->call('togglePromote', $track->id);

        $this->assertTrue($track->refresh()->is_promoted);
    }

    public function test_an_admin_can_un_promote_a_track_from_the_card(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->promoted()->create();

        Livewire::actingAs($admin)
            ->test(StreamIndex::class)
            ->call('togglePromote', $track->id);

        $this->assertFalse($track->refresh()->is_promoted);
    }

    public function test_a_user_without_the_permission_cannot_promote_a_track(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);

        $uploader = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        // A hand-crafted call: the button is not rendered for a
        // listener, but the action must refuse the change anyway.
        Livewire::actingAs($listener->refresh())
            ->test(StreamIndex::class)
            ->call('togglePromote', $track->id);

        $this->assertFalse($track->refresh()->is_promoted);
    }

    public function test_a_guest_cannot_promote_a_track(): void
    {
        $uploader = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        Livewire::test(StreamIndex::class)
            ->call('togglePromote', $track->id);

        $this->assertFalse($track->refresh()->is_promoted);
    }

    public function test_a_private_track_cannot_be_promoted(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->private()->create();

        Livewire::actingAs($admin)
            ->test(StreamIndex::class)
            ->call('togglePromote', $track->id);

        $this->assertFalse($track->refresh()->is_promoted);
    }

    public function test_the_promote_permission_is_held_by_the_admin_and_the_super_admin(): void
    {
        $permission = Permission::query()
            ->where('name', UserPermission::PromoteTracks->value)
            ->firstOrFail();

        foreach ([UserRole::Admin, UserRole::SuperAdmin] as $role) {
            $roles = Role::query()->where('name', $role->value)->firstOrFail();

            $this->assertTrue(
                $roles->permissions->contains('id', $permission->id),
                'The '.$role->value.' role must hold the promote-tracks permission.',
            );
        }

        // A listener must NOT hold it.
        $listener = Role::query()->where('name', UserRole::Listener->value)->firstOrFail();

        $this->assertFalse($listener->permissions->contains('id', $permission->id));
    }
}
