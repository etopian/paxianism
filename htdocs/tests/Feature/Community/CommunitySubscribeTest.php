<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\ToggleSubscription;
use App\Livewire\Communities\Create as CommunityCreate;
use App\Livewire\Communities\Discover as CommunityDiscover;
use App\Livewire\Communities\Show as CommunityShow;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the subscribe / unsubscribe flow.
 * Pins the action's contract: idempotent toggle,
 * owner cannot unsubscribe, banned users cannot
 * subscribe, counter cache stays in sync.
 */
class CommunitySubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscribing_a_user_increments_subscribers_count(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new ToggleSubscription)->toggle($community);

        $this->assertSame(2, $community->fresh()->subscribers_count);
        $this->assertDatabaseHas('community_members', [
            'community_id' => $community->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_subscribing_twice_results_in_no_membership(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new ToggleSubscription)->toggle($community);
        (new ToggleSubscription)->toggle($community);

        $this->assertDatabaseMissing('community_members', [
            'community_id' => $community->id,
            'user_id' => $user->id,
        ]);
        $this->assertSame(1, $community->fresh()->subscribers_count);
    }

    public function test_guest_cannot_subscribe(): void
    {
        $community = Community::factory()->create();

        // Not acting as a user -- the action's
        // Auth::id() returns null and the
        // toggle is a silent no-op.
        $result = (new ToggleSubscription)->toggle($community);

        $this->assertNull($result);
        $this->assertSame(1, $community->fresh()->subscribers_count);
    }

    public function test_owner_cannot_unsubscribe(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        (new ToggleSubscription)->toggle($community);

        // Owner's CommunityMember row remains.
        $this->assertDatabaseHas('community_members', [
            'community_id' => $community->id,
            'user_id' => $community->owner_id,
            'role' => CommunityRole::Owner->value,
        ]);
        $this->assertSame(1, $community->fresh()->subscribers_count);
    }

    public function test_banned_user_cannot_subscribe(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        CommunityBan::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'banned_by' => $community->owner_id,
            'reason' => 'spam',
        ]);
        $this->actingAs($user);

        (new ToggleSubscription)->toggle($community);

        $this->assertDatabaseMissing('community_members', [
            'community_id' => $community->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_discover_page_renders_for_guests(): void
    {
        $community = Community::factory()->create();

        Livewire::test(CommunityDiscover::class)
            ->assertSee($community->name)
            ->assertSee('Sign in to join');
    }

    public function test_discover_page_shows_joined_badge_for_subscribers(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $user->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);
        $this->actingAs($user);

        Livewire::test(CommunityDiscover::class)
            ->assertSee($community->name)
            ->assertSee('Joined');
    }

    public function test_discover_page_displays_empty_state_when_no_communities(): void
    {
        Livewire::test(CommunityDiscover::class)
            ->assertSee('No communities yet.');
    }

    public function test_show_page_renders_for_guests(): void
    {
        $community = Community::factory()->create();

        Livewire::test(CommunityShow::class, ['community' => $community])
            ->assertSee($community->name)
            ->assertSee('Sign in to join');
    }

    public function test_show_page_renders_for_authed_users_with_join_button(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityShow::class, ['community' => $community])
            ->assertSee($community->name)
            ->assertSee('Join');
    }

    public function test_show_page_renders_pinned_post_at_top(): void
    {
        $community = Community::factory()->create();
        $pinned = CommunityPost::factory()
            ->pinned()
            ->create(['community_id' => $community->id, 'title' => 'Pinned post']);
        $normal = CommunityPost::factory()
            ->create(['community_id' => $community->id, 'title' => 'Normal post', 'score' => 100]);

        $component = Livewire::test(CommunityShow::class, ['community' => $community]);
        $posts = $component->viewData('posts');

        $this->assertSame($pinned->id, $posts->items()[0]->id);
    }

    public function test_create_page_creates_a_community_with_owner_membership(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityCreate::class)
            ->set('name', 'Test Community')
            ->set('description', 'A test community')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('communities', [
            'name' => 'Test Community',
            'description' => 'A test community',
            'owner_id' => $user->id,
        ]);

        $community = Community::where('name', 'Test Community')->first();
        $this->assertDatabaseHas('community_members', [
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Owner->value,
        ]);
    }

    public function test_create_page_validates_required_name(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityCreate::class)
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);
    }

    public function test_create_page_validates_min_name_length(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityCreate::class)
            ->set('name', 'ab')
            ->call('save')
            ->assertHasErrors(['name' => 'min']);
    }

    public function test_create_page_generates_a_unique_slug_from_name(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityCreate::class)
            ->set('name', 'My Cool Community')
            ->call('save');

        $this->assertDatabaseHas('communities', [
            'name' => 'My Cool Community',
            'slug' => 'my-cool-community',
        ]);
    }

    public function test_show_page_vote_method_upvotes_a_post_on_the_feed(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'score' => 0,
            'upvotes_count' => 0,
        ]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityShow::class, ['community' => $community])
            ->call('vote', $post->id, 1);

        $this->assertSame(1, $post->fresh()->score);
        $this->assertSame(1, $post->fresh()->upvotes_count);
    }

    public function test_show_page_vote_method_rejects_a_post_from_another_community(): void
    {
        $community = Community::factory()->create();
        $otherCommunity = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $otherCommunity->id,
            'score' => 0,
            'upvotes_count' => 0,
        ]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityShow::class, ['community' => $community])
            ->call('vote', $post->id, 1);

        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_show_page_vote_method_is_a_no_op_for_unknown_post_id(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityShow::class, ['community' => $community])
            ->call('vote', 999999, 1)
            ->assertHasNoErrors();
    }
}
