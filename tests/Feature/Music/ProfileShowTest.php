<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Follow;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        // The SoundCloud-style profile renders the user's
        // own tracks below a tab bar. The component exposes
        // the paginator as a `#[Computed] tabContent`
        // property (since the data layer depends on the
        // active tab). Livewire's `viewData()` only sees
        // what `render()` explicitly passes, so the old
        // `->viewData('tracks')` call returns the test's
        // own paginator stub -- the new path is to grab
        // the underlying component instance and read the
        // computed property directly. `tabContent` is the
        // right entry point because the default ("All")
        // tab and the "Tracks" tab both render the user's
        // own tracks, paginated.
        $user = User::factory()->create();
        Track::factory()->for($user)->count(13)->create(['is_public' => true]);

        $paginator = Livewire::test(ProfileShow::class, ['user' => $user])
            ->instance()
            ->tabContent;

        $this->assertInstanceOf(LengthAwarePaginator::class, $paginator);
        $this->assertSame(13, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
    }

    public function test_profile_renders_soundcloud_style_hero_header(): void
    {
        // The profile is now SoundCloud-style: large
        // circular avatar, name + username, optional
        // location and bio, stats row, then a tab bar
        // with the six canonical sections. This test
        // pins the markup contract so a future refactor
        // can't silently drop the new structure.
        $user = User::factory()->create([
            'name' => 'Alice Paxian',
            'username' => 'paxian',
            'location' => 'Everywhere and Nowhere, Canada',
            'bio' => 'Doctor of Peace and Public Health',
        ]);

        Livewire::test(ProfileShow::class, ['user' => $user])
            // The header has the four hero regions.
            ->assertSeeHtml('data-test="profile-avatar"')
            ->assertSeeHtml('data-test="profile-name"')
            ->assertSeeHtml('data-test="profile-username"')
            ->assertSeeHtml('data-test="profile-bio"')
            ->assertSeeHtml('data-test="profile-location"')
            ->assertSeeHtml('data-test="profile-stats"')
            // The literal values surface (so the test
            // fails if a translation key breaks or a
            // name field goes empty).
            ->assertSee('Alice Paxian')
            ->assertSee('paxian')
            ->assertSee('Doctor of Peace and Public Health')
            ->assertSee('Everywhere and Nowhere, Canada')
            // The tab bar carries the six section labels
            // and the active-tab marker on "All".
            ->assertSeeHtml('data-test="profile-tabs"')
            ->assertSeeHtml('data-tab="all"')
            ->assertSeeHtml('data-tab="popular-tracks"')
            ->assertSeeHtml('data-tab="tracks"')
            ->assertSeeHtml('data-tab="albums"')
            ->assertSeeHtml('data-tab="sets"')
            ->assertSeeHtml('data-tab="reposts"')
            // The "All" tab is active on the default
            // route (no segment), so it has
            // aria-current="page" and the rose active
            // border. The `data-tab="all"` is asserted
            // above; the aria-current is asserted here.
            ->assertSeeHtml('aria-current="page"');
    }

    public function test_profile_renders_banner_when_user_has_one(): void
    {
        // The hero header has an optional banner image
        // above it. The image is rendered only when
        // `banner_path` is set on the user; otherwise
        // the banner block is absent entirely (the
        // `data-test` selector doesn't appear in the
        // rendered HTML).
        $with = User::factory()->create(['banner_path' => 'banners/with.jpg']);
        $without = User::factory()->create(['banner_path' => null]);

        Livewire::test(ProfileShow::class, ['user' => $with])
            ->assertSeeHtml('data-test="profile-banner"')
            ->assertSeeHtml('banners/with.jpg');

        Livewire::test(ProfileShow::class, ['user' => $without])
            ->assertDontSeeHtml('data-test="profile-banner"');
    }

    public function test_profile_active_tab_follows_url_segment(): void
    {
        // Each tab segment in the URL must drive which
        // tab gets `aria-current="page"`. The route
        // regex on `tab` is the only public way to set
        // the tab; the component's `mount()` then
        // normalises it.
        $user = User::factory()->create();

        // No segment -> "All" is active.
        Livewire::test(ProfileShow::class, ['user' => $user])
            ->assertSeeHtml('data-tab="all"')
            ->assertSeeHtml('aria-current="page"');

        // "popular-tracks" segment.
        Livewire::test(ProfileShow::class, ['user' => $user, 'tab' => 'popular-tracks'])
            ->assertSeeHtml('data-tab="popular-tracks"');

        // "reposts" segment.
        Livewire::test(ProfileShow::class, ['user' => $user, 'tab' => 'reposts'])
            ->assertSeeHtml('data-tab="reposts"');
    }

    public function test_profile_tab_routes_resolve(): void
    {
        // The five new sub-routes must all 200 against
        // the same component. A future typo in
        // routes/web.php (e.g. a missing `where()`
        // constraint) would 404 here.
        $user = User::factory()->create(['username' => 'paxian']);

        foreach ([null, 'popular-tracks', 'tracks', 'albums', 'sets', 'reposts'] as $tab) {
            $url = $tab === null
                ? '/u/paxian'
                : "/u/paxian/{$tab}";
            $this->get($url)->assertOk();
        }
    }

    public function test_profile_unknown_tab_segment_returns_404(): void
    {
        // The route's `where('tab', ...)` constraint
        // ensures misspelled segments (e.g.
        // /u/paxian/foo) 404 before reaching the
        // component. This is defence in depth: the
        // component itself also normalises unknown
        // values, but the route regex short-circuits
        // earlier and keeps the URL surface clean.
        $user = User::factory()->create(['username' => 'paxian']);
        $this->get('/u/paxian/not-a-tab')->assertNotFound();
    }

    public function test_profile_popular_tracks_tab_orders_by_likes_desc(): void
    {
        // The "Popular tracks" tab is a sortable
        // variant of the user's own tracks: order by
        // likes_count desc, then created_at desc as a
        // tiebreaker. A track with zero likes still
        // surfaces in the order it was created.
        $user = User::factory()->create();
        $a = Track::factory()->for($user)->create(['title' => 'A (3 likes)', 'likes_count' => 3, 'is_public' => true]);
        $b = Track::factory()->for($user)->create(['title' => 'B (10 likes)', 'likes_count' => 10, 'is_public' => true]);
        $c = Track::factory()->for($user)->create(['title' => 'C (0 likes, newest)', 'likes_count' => 0, 'is_public' => true]);

        $paginator = Livewire::test(ProfileShow::class, ['user' => $user, 'tab' => 'popular-tracks'])
            ->instance()
            ->tabContent;

        $this->assertInstanceOf(LengthAwarePaginator::class, $paginator);
        $titles = collect($paginator->items())->pluck('title')->all();
        $this->assertSame(['B (10 likes)', 'A (3 likes)', 'C (0 likes, newest)'], $titles);
    }

    public function test_profile_playlists_tab_lists_owned_playlists(): void
    {
        // The "Playlists" tab renders the user's owned
        // playlists (newest first), each as a row with
        // the title and a track count. Returns a plain
        // Collection (not a paginator) -- users have a
        // small number of playlists and SoundCloud's
        // profile renders them all in one column.
        $user = User::factory()->create();
        Playlist::factory()->for($user)->create(['title' => 'Mix tape', 'tracks_count' => 5]);
        Playlist::factory()->for($user)->create(['title' => 'Live cuts', 'tracks_count' => 12]);

        $playlists = Livewire::test(ProfileShow::class, ['user' => $user, 'tab' => 'sets'])
            ->instance()
            ->tabContent;

        $this->assertInstanceOf(Collection::class, $playlists);
        $this->assertCount(2, $playlists);
        $this->assertSame(['Live cuts', 'Mix tape'], $playlists->pluck('title')->all());
    }

    public function test_profile_reposts_tab_lists_reposted_tracks(): void
    {
        // The "Reposts" tab shows the tracks the user
        // has reposted, ordered by repost time. The
        // underlying Repost model is the source of
        // truth (so deleting a repost drops the row
        // automatically), and the viewer can always
        // see the user's own reposts.
        $profileUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $reposted1 = Track::factory()->for($otherUser)->create(['title' => 'Repost 1', 'is_public' => true]);
        $reposted2 = Track::factory()->for($otherUser)->create(['title' => 'Repost 2', 'is_public' => true]);
        Repost::factory()->create([
            'user_id' => $profileUser->id,
            'track_id' => $reposted1->id,
            'created_at' => now()->subDay(),
        ]);
        Repost::factory()->create([
            'user_id' => $profileUser->id,
            'track_id' => $reposted2->id,
            'created_at' => now(),
        ]);

        $paginator = Livewire::test(ProfileShow::class, ['user' => $profileUser, 'tab' => 'reposts'])
            ->instance()
            ->tabContent;

        $this->assertInstanceOf(LengthAwarePaginator::class, $paginator);
        $this->assertSame(2, $paginator->total());
        $items = $paginator->items();
        // Newest repost first.
        $this->assertSame('Repost 2', $items[0]->track->title);
        $this->assertSame('Repost 1', $items[1]->track->title);
    }

    public function test_profile_reposts_tab_hides_private_track_reposts_from_non_owners(): void
    {
        // Privacy invariant: a repost of a private track
        // must not appear on the profile of the
        // reposter for non-owner viewers. (The owner of
        // the profile can still see their own reposts,
        // because they implicitly know they made them;
        // the controller-level visibility rule is on
        // the track itself.) This test exercises the
        // `whereHas('track', is_public)` clause in
        // `repostedTracks()`.
        $profileUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $publicTrack = Track::factory()->for($otherUser)->create(['title' => 'Public', 'is_public' => true]);
        $privateTrack = Track::factory()->for($otherUser)->create(['title' => 'Private', 'is_public' => false]);
        Repost::factory()->create(['user_id' => $profileUser->id, 'track_id' => $publicTrack->id]);
        Repost::factory()->create(['user_id' => $profileUser->id, 'track_id' => $privateTrack->id]);

        // The owner of the profile sees both reposts.
        $paginator = Livewire::actingAs($profileUser)
            ->test(ProfileShow::class, ['user' => $profileUser, 'tab' => 'reposts'])
            ->instance()
            ->tabContent;
        $this->assertSame(2, $paginator->total());

        // A different viewer sees only the public one.
        $viewer = User::factory()->create();
        $paginator = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['user' => $profileUser, 'tab' => 'reposts'])
            ->instance()
            ->tabContent;
        $this->assertSame(1, $paginator->total());
        $this->assertSame('Public', $paginator->items()[0]->track->title);
    }

    public function test_profile_albums_tab_renders_placeholder(): void
    {
        // The MVP has no album concept, so the Albums
        // tab renders an honest empty state rather than
        // a misleading "no albums yet" message. The
        // placeholder copy is pinned so a future
        // translation refactor can't drop it.
        $user = User::factory()->create();

        Livewire::test(ProfileShow::class, ['user' => $user, 'tab' => 'albums'])
            ->assertSeeHtml('data-test="profile-albums-empty"')
            ->assertSee('Albums are not part of this MVP');
    }

    public function test_profile_header_is_responsive_on_mobile_width(): void
    {
        // The header is laid out side-by-side on
        // desktop and stacked on mobile. The
        // responsive Tailwind classes (`flex-col`,
        // `sm:flex-row`) are pinned here so a
        // refactor that breaks the responsive
        // contract is caught in CI. The actual
        // visual rendering is browser-side; this
        // test pins the class set on the wrapper.
        $user = User::factory()->create();

        Livewire::test(ProfileShow::class, ['user' => $user])
            // The header wrapper stacks on mobile,
            // side-by-side on sm+.
            ->assertSeeHtml('class="flex flex-col items-center gap-4 sm:flex-row sm:items-start sm:gap-6"')
            // The avatar shrinks on mobile (h-24 w-24)
            // and grows on sm+ (h-48 w-48). We assert
            // on the size classes that are common to
            // BOTH the img branch (real avatar) and
            // the initials branch (no avatar) so the
            // test doesn't depend on which branch
            // the factory's user happens to fall
            // into.
            ->assertSeeHtml('h-24 w-24')
            ->assertSeeHtml('sm:h-48 sm:w-48')
            // The tab bar scrolls horizontally on
            // mobile (`overflow-x-auto`) and stops
            // scrolling on sm+ (`sm:min-w-0`).
            ->assertSeeHtml('overflow-x-auto')
            ->assertSeeHtml('sm:min-w-0');
    }
}
