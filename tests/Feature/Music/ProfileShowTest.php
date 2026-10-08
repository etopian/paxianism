<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Follow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_for_guest(): void
    {
        $user = User::factory()->create(['name' => 'Alice', 'username' => 'alice']);

        Livewire::test(ProfileShow::class, ['user' => $user])
            ->assertOk()
            ->assertSee('Alice')
            ->assertSee('alice');
    }

    public function test_resolves_by_username(): void
    {
        $user = User::factory()->create(['username' => 'bob']);

        $this->get('/u/bob')
            ->assertOk()
            ->assertSee('bob');
    }

    public function test_404_for_missing_user(): void
    {
        $this->get('/u/nobody-here')
            ->assertNotFound();
    }

    public function test_shows_only_public_tracks_to_others(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Track::factory()->for($owner)->create(['title' => 'Public Track', 'is_public' => true]);
        Track::factory()->for($owner)->create(['title' => 'Private Track', 'is_public' => false]);

        $this->actingAs($other);

        Livewire::test(ProfileShow::class, ['user' => $owner])
            ->assertSee('Public Track')
            ->assertDontSee('Private Track');
    }

    public function test_owner_sees_their_own_private_tracks(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for($owner)->create(['title' => 'My Public', 'is_public' => true]);
        Track::factory()->for($owner)->create(['title' => 'My Private', 'is_public' => false]);

        $this->actingAs($owner);

        Livewire::test(ProfileShow::class, ['user' => $owner])
            ->assertSee('My Public')
            ->assertSee('My Private');
    }

    public function test_guest_does_not_see_follow_button(): void
    {
        $user = User::factory()->create();

        Livewire::test(ProfileShow::class, ['user' => $user])
            ->assertDontSee('profile-follow-button', false);
    }

    public function test_owner_does_not_see_follow_button_on_their_own_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(ProfileShow::class, ['user' => $user])
            ->assertDontSee('profile-follow-button', false);
    }

    public function test_other_user_sees_follow_button_and_can_toggle(): void
    {
        $profile = User::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer);

        Livewire::test(ProfileShow::class, ['user' => $profile])
            ->assertSee('Follow')
            ->call('toggleFollow')
            ->assertHasNoErrors()
            ->assertSee('Following');

        $this->assertDatabaseHas('follows', [
            'follower_id' => $viewer->id,
            'followed_id' => $profile->id,
        ]);
    }

    public function test_followers_count_is_displayed(): void
    {
        $profile = User::factory()->create();
        $followers = User::factory()->count(3)->create();
        foreach ($followers as $follower) {
            Follow::factory()->create([
                'follower_id' => $follower->id,
                'followed_id' => $profile->id,
            ]);
        }

        $component = Livewire::test(ProfileShow::class, ['user' => $profile->fresh()]);

        // The dl row uses `data-test="profile-followers-count"`.
        $this->assertSame('3', (string) $component->viewData('user')->followers_count);
    }

    public function test_pagination_present_when_more_than_per_page(): void
    {
        $user = User::factory()->create();
        Track::factory()->for($user)->count(13)->create(['is_public' => true]);

        $paginator = Livewire::test(ProfileShow::class, ['user' => $user])
            ->viewData('tracks');

        $this->assertSame(13, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
    }
}
