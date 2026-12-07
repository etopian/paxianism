<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\PostTrackToCommunity;
use App\Livewire\Communities\PostTrackToCommunityModal;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the "Post to community"
 * action and its modal component.
 *
 * The action is the single mutation
 * point for the track-card three-dot
 * "Post to community" item. The modal
 * (PostTrackToCommunityModal) is a
 * thin Livewire wrapper that dispatches
 * the open() handler on a window
 * event and forwards submit() to the
 * action. Both surfaces are covered
 * here.
 */
class PostTrackToCommunityTest extends TestCase
{
    use RefreshDatabase;

    public function test_action_creates_a_text_post_with_a_pinned_track(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $post = (new PostTrackToCommunity)->execute($track, $community, title: 'Check this out', body: 'Loved making this one.');

        $this->assertSame(CommunityPost::class, $post::class);
        $this->assertSame($community->id, $post->community_id);
        $this->assertSame(PersonaTest::personaOf($user)->id, $post->persona_id);
        $this->assertSame($track->id, $post->pinned_track_id);
        $this->assertSame('Check this out', $post->title);
        $this->assertSame('Loved making this one.', $post->body);
    }

    public function test_action_creates_a_post_without_a_title_or_body_when_none_provided(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $post = (new PostTrackToCommunity)->execute($track, $community);

        $this->assertNull($post->title);
        $this->assertNull($post->body);
        $this->assertSame($track->id, $post->pinned_track_id);
    }

    public function test_action_rejects_a_private_track(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => false]);

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        try {
            (new PostTrackToCommunity)->execute($track, $community);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('track', $e->errors());

            throw $e;
        }
    }

    public function test_action_rejects_a_user_who_is_not_a_member_of_the_community(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        try {
            (new PostTrackToCommunity)->execute($track, $community);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('community', $e->errors());

            throw $e;
        }
    }

    public function test_action_rejects_a_banned_user(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        CommunityBan::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'banned_by' => $community->owner_id,
            'reason' => 'spam',
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        try {
            (new PostTrackToCommunity)->execute($track, $community);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('community', $e->errors());

            throw $e;
        }
    }

    public function test_action_rejects_a_guest(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->expectException(ValidationException::class);
        (new PostTrackToCommunity)->execute($track, $community);
    }

    public function test_action_rejects_flair_when_community_disallows_it(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()
            ->withSettings(['allow_post_flair' => false])
            ->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        try {
            (new PostTrackToCommunity)->execute($track, $community, flair: 'feedback');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('flair', $e->errors());

            throw $e;
        }
    }

    public function test_action_accepts_flair_when_community_allows_it(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()
            ->withSettings(['allow_post_flair' => true])
            ->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $this->actingAs($user);

        $post = (new PostTrackToCommunity)->execute($track, $community, flair: 'feedback');

        $this->assertSame('feedback', $post->flair);
    }

    public function test_modal_opens_when_dispatched(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(PostTrackToCommunityModal::class)
            ->assertSet('open', false)
            ->dispatch('post-track-to-community', trackId: $track->id, trackTitle: $track->title, trackUploaderSlug: PersonaTest::personaOf($user)->slug)
            ->assertSet('open', true)
            ->assertSet('trackId', $track->id)
            ->assertSet('trackTitle', $track->title)
            ->assertSet('trackUploaderSlug', PersonaTest::personaOf($user)->slug);
    }

    public function test_modal_lists_the_users_joined_communities(): void
    {
        $user = User::factory()->create();
        $apple = Community::factory()->create(['name' => 'Apple']);
        $banana = Community::factory()->create(['name' => 'Banana']);
        $cherry = Community::factory()->create(['name' => 'Cherry']);
        foreach ([$apple, $banana, $cherry] as $community) {
            CommunityMember::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => CommunityRole::Member->value,
                'joined_at' => now(),
            ]);
        }

        $component = Livewire::actingAs($user)
            ->test(PostTrackToCommunityModal::class)
            ->dispatch('post-track-to-community', trackId: 1);

        // The community selector is rendered with
        // each joined community as an <option>.
        // The myCommunities computed property
        // orders them by name (alphabetical), so
        // the slug list is deterministic regardless
        // of insertion order.
        $slugs = $component->viewData('myCommunities')->pluck('slug')->all();
        $this->assertSame(
            [$apple->slug, $banana->slug, $cherry->slug],
            $slugs,
            'Modal should list the user\'s joined communities in alphabetical order.',
        );
    }

    public function test_modal_submit_creates_a_pinned_track_post_and_closes(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(PostTrackToCommunityModal::class)
            ->dispatch('post-track-to-community', trackId: $track->id)
            ->set('selectedCommunityId', $community->id)
            ->set('title', 'Test post')
            ->set('body', 'Great track')
            ->call('submit')
            ->assertSet('open', false)
            ->assertDispatched('post-track-to-community-completed');

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'pinned_track_id' => $track->id,
            'title' => 'Test post',
            'body' => 'Great track',
        ]);
    }

    public function test_modal_submit_requires_a_community(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(PostTrackToCommunityModal::class)
            ->dispatch('post-track-to-community', trackId: $track->id)
            ->set('title', 'Test post')
            ->call('submit')
            ->assertSet('open', true)
            ->assertHasErrors(['selectedCommunityId'])
            ->assertNotDispatched('post-track-to-community-completed');
    }

    public function test_modal_submit_with_no_track_id_is_a_no_op(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(PostTrackToCommunityModal::class)
            ->call('submit')
            ->assertSet('open', false);
    }

    public function test_modal_for_a_guest_shows_no_community_selector(): void
    {
        // Guests can never call the action (it
        // requires auth), but the modal can still
        // be opened on a page -- the myCommunities
        // collection is empty and the view shows
        // a "join a community first" message.
        Livewire::test(PostTrackToCommunityModal::class)
            ->dispatch('post-track-to-community', trackId: 1)
            ->assertSet('open', true)
            ->assertViewHas('myCommunities', function ($communities): bool {
                return $communities->isEmpty();
            });
    }
}
