<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for the community URL space.
 *
 * Pins the contract that the route order
 * (the more-specific literal segments win
 * over the dynamic post id) is preserved
 * when new routes are added. A regression
 * here would let URLs like
 * `/c/music/mods` resolve to a post with
 * id=mods (which fails route-model
 * binding with a 404 in the test env
 * but could leak through differently in
 * production).
 *
 * Also pins the URL-smuggling guard on
 * `Communities\Posts\Show::mount()`:
 * navigating to `/c/music/post/42` when
 * post 42 lives in `/c/gaming` must 404.
 */
class CommunityRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_discover_route_resolves_for_guests(): void
    {
        $this->get(route('communities.discover'))
            ->assertOk();
    }

    public function test_show_route_resolves_with_a_valid_slug(): void
    {
        $community = Community::factory()->create();
        $this->get(route('communities.show', ['community' => $community->slug]))
            ->assertOk();
    }

    public function test_show_route_404s_for_an_unknown_slug(): void
    {
        $this->get(route('communities.show', ['community' => 'does-not-exist']))
            ->assertNotFound();
    }

    public function test_mods_route_resolves_for_guests(): void
    {
        $community = Community::factory()->create();
        $this->get(route('communities.mods', ['community' => $community->slug]))
            ->assertOk();
    }

    public function test_create_route_requires_auth(): void
    {
        $this->get(route('communities.create'))->assertRedirect(route('login'));
    }

    public function test_modlog_route_403s_for_guests(): void
    {
        $community = Community::factory()->create();
        $this->get(route('communities.modlog', ['community' => $community->slug]))
            ->assertForbidden();
    }

    public function test_modlog_route_403s_for_non_mods(): void
    {
        $community = Community::factory()->create();
        $stranger = User::factory()->create();
        $this->actingAs($stranger);

        $this->get(route('communities.modlog', ['community' => $community->slug]))
            ->assertForbidden();
    }

    public function test_modlog_route_200s_for_moderator(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $this->actingAs($mod);

        $this->get(route('communities.modlog', ['community' => $community->slug]))
            ->assertOk();
    }

    public function test_settings_route_403s_for_non_admins(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $this->actingAs($mod);

        $this->get(route('communities.settings', ['community' => $community->slug]))
            ->assertForbidden();
    }

    public function test_settings_route_200s_for_owner(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        $this->get(route('communities.settings', ['community' => $community->slug]))
            ->assertOk();
    }

    public function test_post_show_route_404s_for_a_post_in_a_different_community(): void
    {
        $communityA = Community::factory()->create();
        $communityB = Community::factory()->create();
        $postInA = CommunityPost::factory()->create(['community_id' => $communityA->id]);

        // Hit the URL for community B but with a post
        // id that lives in community A. The
        // Communities\Posts\Show::mount() guard 404s
        // this rather than rendering the cross-
        // community post.
        $this->get(route('community_posts.show', [
            'community' => $communityB->slug,
            'post' => $postInA->id,
        ]))->assertNotFound();
    }

    public function test_post_show_route_200s_for_a_post_in_the_correct_community(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);

        $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->assertOk();
    }

    public function test_mods_route_wins_over_post_id_route_for_url_segments(): void
    {
        // This test pins the route order. The
        // /c/{community:slug}/mods route is
        // declared BEFORE the /c/{community:slug}/post/{post}
        // route, so a request to
        // `/c/{slug}/mods` resolves to the
        // mods page, not a (404) attempt to
        // bind `mods` as a post id.
        $community = Community::factory()->create();
        $this->get("/c/{$community->slug}/mods")
            ->assertOk()
            ->assertSee('Moderators of c/'.$community->slug);
    }
}
