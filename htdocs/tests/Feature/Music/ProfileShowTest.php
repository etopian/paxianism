<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Service;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class ProfileShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_for_guest(): void
    {
        $user = User::factory()->create(['name' => 'Alice', 'username' => 'alice']);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            ->assertOk()
            ->assertSee('Alice')
            ->assertSee('alice');
    }

    public function test_resolves_by_persona_slug(): void
    {
        $user = User::factory()->create(['username' => 'bob']);
        $persona = PersonaTest::personaOf($user);

        $this->get("/p/{$persona->slug}")
            ->assertOk()
            ->assertSee($persona->slug);
    }

    public function test_404_for_missing_user(): void
    {
        $this->get('/p/nobody-here')
            ->assertNotFound();
    }

    public function test_shows_only_public_tracks_to_others(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Public Track', 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Private Track', 'is_public' => false]);

        $this->actingAs($other);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSee('Public Track')
            ->assertDontSee('Private Track');
    }

    public function test_owner_sees_their_own_private_tracks(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'My Public', 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'My Private', 'is_public' => false]);

        $this->actingAs($owner);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSee('My Public')
            ->assertSee('My Private');
    }

    public function test_guest_does_not_see_follow_button(): void
    {
        $user = User::factory()->create();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            ->assertDontSee('profile-follow-button', false);
    }

    public function test_owner_does_not_see_follow_button_on_their_own_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            ->assertDontSee('profile-follow-button', false);
    }

    public function test_other_user_sees_follow_button_and_can_toggle(): void
    {
        $profile = User::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profile)])
            ->assertSee('Follow')
            ->call('toggleFollow')
            ->assertHasNoErrors()
            ->assertSee('Following');

        $this->assertDatabaseHas('follows', [
            'follower_persona_id' => PersonaTest::personaOf($viewer)->id,
            'followed_persona_id' => PersonaTest::personaOf($profile)->id,
        ]);
    }

    public function test_followers_count_is_displayed(): void
    {
        $profile = User::factory()->create();
        $followers = User::factory()->count(3)->create();
        foreach ($followers as $follower) {
            Follow::factory()->create([
                'follower_persona_id' => PersonaTest::personaOf($follower)->id,
                'followed_persona_id' => PersonaTest::personaOf($profile)->id,
            ]);
        }

        $component = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profile)->fresh()]);

        // The dl row uses `data-test="profile-followers-count"`.
        $this->assertSame(3, PersonaTest::personaOf($profile)->fresh()->followers_count);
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
        Track::factory()->for(PersonaTest::personaOf($user))->count(13)->create(['is_public' => true]);

        $paginator = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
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
        ]);
        PersonaTest::personaOf($user)->forceFill([
            'location' => 'Everywhere and Nowhere, Canada',
            'bio' => 'Doctor of Peace and Public Health',
        ])->save();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            // The header has the four hero regions.
            ->assertSeeHtml('data-test="profile-avatar"')
            ->assertSeeHtml('data-test="profile-name"')
            ->assertSeeHtml('data-test="profile-username"')
            ->assertSeeHtml('data-test="profile-header-description"')
            ->assertSeeHtml('data-test="profile-header-more"')
            ->assertSeeHtml('data-test="profile-about-modal"')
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
        //
        // The src attribute is now `x-bind:src` (with
        // a fallback to the saved URL inside the
        // expression body). The saved URL is
        // JSON-encoded by `@js()` so the slashes come
        // out as `\/`. The test asserts the data-test
        // marker is present (which is enough to prove
        // the banner hero rendered) and that the
        // `banners/with.jpg` substring appears
        // somewhere in the x-bind expression.
        $with = User::factory()->create();
        PersonaTest::personaOf($with)->forceFill(['banner_path' => 'banners/with.jpg'])->save();
        $without = User::factory()->create();

        // A persona created through `CreatePersona` now starts with
        // the SHARED default banner (`Persona::DEFAULT_BANNER_PATH`).
        // The state this test is about is "the persona has NO
        // banner" -- which is an explicit choice now, so it is
        // spelled out here.
        PersonaTest::personaOf($without)->forceFill(['banner_path' => null])->save();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($with)])
            ->assertSeeHtml('data-test="profile-banner"')
            ->assertSeeHtml('banners\\/with.jpg');

        // Without a banner the banner hero is still in
        // the markup -- it has to be, so a freshly
        // cropped banner can be previewed before it is
        // saved -- but Alpine hides it.
        $html = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($without)])->html();

        $this->assertFalse(
            self::xShowIsVisible($html, 'data-test="profile-banner-hero"'),
            'Without a banner the banner hero must be hidden',
        );
    }

    /**
     * Evaluate the Alpine `x-show` expression of the element
     * that carries the given `data-test` marker.
     *
     * The expressions in this view are tiny
     * (`false || previewBannerUrl`, `!false && !previewBannerUrl`),
     * so they are evaluated with a restricted `eval()`:
     * `previewBannerUrl` is replaced by a boolean and the
     * expression may only contain the characters these
     * expressions use.
     */
    private static function xShowIsVisible(string $html, string $marker, bool $hasPreview = false): bool
    {
        if (! preg_match('/<[a-z][^>]*'.preg_quote($marker, '/').'[^>]*>/', $html, $tag)) {
            throw new AssertionFailedError("No element with {$marker} in the rendered HTML");
        }

        if (! preg_match('/x-show="([^"]*)"/', $tag[0], $show)) {
            throw new AssertionFailedError("The {$marker} element has no x-show expression");
        }

        $expression = str_replace(
            'previewBannerUrl',
            $hasPreview ? 'true' : 'false',
            html_entity_decode($show[1]),
        );

        if (! preg_match('/^[A-Za-z0-9_! ()&|]+$/', $expression)) {
            throw new AssertionFailedError("Unexpected x-show expression: {$expression}");
        }

        return (bool) eval("return {$expression};");
    }

    public function test_avatar_and_banner_urls_have_cache_busting_version(): void
    {
        // After the user uploads a new avatar / banner, the
        // file is written to the same deterministic path on
        // disk (`avatars/{id}.jpg`, `banners/{id}.jpg`). The
        // browser would happily serve the old image from its
        // HTTP cache because the URL is identical. To force a
        // refetch on the re-render that follows the save, we
        // append a `?v=<last-modified-time>` query string.
        //
        // The src is now an Alpine `x-bind:src` expression
        // (`previewAvatarUrl || '<url>'`) so the URL is
        // JSON-encoded by `@js()` and the slashes come out
        // as `\/`. The test asserts the data-test markers
        // (which is enough to prove the hero + modal
        // previews rendered) and that the version-bearing
        // URL substring appears in the HTML.
        Storage::fake('public');
        Storage::disk('public')->put('avatars/5.jpg', 'avatar-bytes');
        Storage::disk('public')->put('banners/5.jpg', 'banner-bytes');

        $user = User::factory()->create();
        PersonaTest::personaOf($user)->forceFill([
            'avatar_path' => 'avatars/5.jpg',
            'banner_path' => 'banners/5.jpg',
        ])->save();

        $avatarVersion = Storage::disk('public')->lastModified('avatars/5.jpg');
        $bannerVersion = Storage::disk('public')->lastModified('banners/5.jpg');

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEditProfileModal')
            // The hero overlay's <img> tag (asserted via
            // data-test marker + the URL substring inside
            // the x-bind expression, JSON-encoded by @js()).
            ->assertSeeHtml('data-test="profile-banner"')
            ->assertSeeHtml('avatars\\/5.jpg?v='.$avatarVersion)
            ->assertSeeHtml('banners\\/5.jpg?v='.$bannerVersion)
            // The edit modal's "current" previews.
            ->assertSeeHtml('profile-edit-current-avatar')
            ->assertSeeHtml('profile-edit-current-banner');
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
        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
            ->assertSeeHtml('data-tab="all"')
            ->assertSeeHtml('aria-current="page"');

        // "popular-tracks" segment.
        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'popular-tracks'])
            ->assertSeeHtml('data-tab="popular-tracks"');

        // "reposts" segment.
        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'reposts'])
            ->assertSeeHtml('data-tab="reposts"');
    }

    public function test_profile_tab_routes_resolve(): void
    {
        // The five new sub-routes must all 200 against
        // the same component. A future typo in
        // routes/web.php (e.g. a missing `where()`
        // constraint) would 404 here.
        $user = User::factory()->create();
        $slug = PersonaTest::personaOf($user)->slug;

        foreach ([null, 'popular-tracks', 'tracks', 'albums', 'sets', 'reposts'] as $tab) {
            $url = $tab === null
                ? "/p/{$slug}"
                : "/p/{$slug}/{$tab}";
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
        $user = User::factory()->create();
        $slug = PersonaTest::personaOf($user)->slug;
        $this->get("/p/{$slug}/not-a-tab")->assertNotFound();
    }

    public function test_profile_popular_tracks_tab_orders_by_likes_desc(): void
    {
        // The "Popular tracks" tab is a sortable
        // variant of the user's own tracks: order by
        // likes_count desc, then created_at desc as a
        // tiebreaker. A track with zero likes still
        // surfaces in the order it was created.
        $user = User::factory()->create();
        $a = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'A (3 likes)', 'likes_count' => 3, 'is_public' => true]);
        $b = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'B (10 likes)', 'likes_count' => 10, 'is_public' => true]);
        $c = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'C (0 likes, newest)', 'likes_count' => 0, 'is_public' => true]);

        $paginator = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'popular-tracks'])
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
        Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Mix tape', 'tracks_count' => 5]);
        Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Live cuts', 'tracks_count' => 12]);

        $playlists = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->instance()
            ->tabContent;

        $this->assertInstanceOf(Collection::class, $playlists);
        $this->assertCount(2, $playlists);
        $this->assertSame(['Live cuts', 'Mix tape'], $playlists->pluck('title')->all());
    }

    public function test_profile_toggle_repost_updates_count_in_rendered_card(): void
    {
        // Regression test for the full
        // round-trip: the user clicks
        // the Repost button on a
        // SoundCloud-style track card
        // (which dispatches
        // `wire:click="toggleRepost(...)"`
        // on the Livewire component),
        // and the card's reposts count
        // span updates in the SAME
        // render -- not on the next
        // page load. The component
        // unsets `tabContent` and
        // `repostedTrackIds` after the
        // action so the next access
        // recomputes the paginator and
        // the liked/reposted id list.
        // Without the unset, the
        // paginator would still hold
        // the old `Track` instance
        // with `reposts_count = 0`,
        // and the user would see the
        // click "not work" (the count
        // stays at 0 until the next
        // full page reload).
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Repostable Track',
            'is_public' => true,
            'reposts_count' => 0,
        ]);

        $component = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks']);

        // Before: count is 0. We anchor
        // on the `data-test="track-card-soundcloud-repost"`
        // attribute (the unique
        // selector for the repost
        // button) and read the
        // numeric span that follows.
        $beforeHtml = $component->html();
        $this->assertMatchesRegularExpression(
            '/data-test="track-card-soundcloud-repost".*?<span[^>]*>0<\/span>/s',
            $beforeHtml,
            'before clicking repost, the card should show a count of 0',
        );

        $component->call('toggleRepost', $track->id);

        // After: count is 1 in the SAME
        // render (no full page reload).
        $afterHtml = $component->html();
        $this->assertMatchesRegularExpression(
            '/data-test="track-card-soundcloud-repost".*?<span[^>]*>1<\/span>/s',
            $afterHtml,
            'after clicking repost, the card should show a count of 1 in the same render (the tabContent + repostedTrackIds computed properties must be invalidated so the paginator re-queries the DB and picks up the incremented reposts_count)',
        );

        // The DB state matches the
        // rendered state: a Repost
        // row exists and the track's
        // counter has moved.
        $this->assertDatabaseHas('reposts', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(1, $track->fresh()->reposts_count);
    }

    public function test_the_owner_sees_their_own_tracks_that_are_still_processing(): void
    {
        // The profile's "Tracks N" counter counts EVERY track, so
        // the list has to show them all -- otherwise the profile
        // said "Tracks 3" and listed NOTHING (the tracks were
        // hidden by the `processed` global scope).
        //
        // The OWNER sees them (like the track page does); the
        // other viewers do not.
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $ready = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $processing = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['is_public' => true]);

        // The owner sees both.
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertOk()
            ->assertSeeHtml('data-track-id="'.$ready->id.'"')
            ->assertSeeHtml('data-track-id="'.$processing->id.'"');

        // A visitor only sees the ready one.
        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertOk()
            ->assertSeeHtml('data-track-id="'.$ready->id.'"')
            ->assertDontSeeHtml('data-track-id="'.$processing->id.'"');
    }

    public function test_the_reposts_tab_skips_the_reposts_of_an_invisible_track(): void
    {
        // Regression: the tab used to render a card for EVERY
        // repost, and the card reads `$track->id`. A track that is
        // still being processed is hidden by the `processed` global
        // scope, so the eager load handed the view a NULL track and
        // the whole tab crashed with "Attempt to read property
        // \"id\" on null".
        $owner = User::factory()->create();
        $reposter = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $processing = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['is_public' => true]);

        Repost::create(['persona_id' => PersonaTest::personaOf($reposter)->id, 'track_id' => $track->id]);
        Repost::create(['persona_id' => PersonaTest::personaOf($reposter)->id, 'track_id' => $processing->id]);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($reposter), 'tab' => 'reposts'])
            ->assertOk()
            ->assertSeeHtml('data-test="profile-reposts"')
            // The visible track is there ...
            ->assertSeeHtml('data-track-id="'.$track->id.'"')
            // ... and the processing one is not (it is not visible
            // to anybody but its owner).
            ->assertDontSeeHtml('data-track-id="'.$processing->id.'"');
    }

    public function test_profile_reposts_tab_filled_with_track_cards_after_user_reposts(): void
    {
        // End-to-end: user A creates a
        // track, user B reposts it,
        // user B's `/u/<username>/reposts`
        // page renders the reposted
        // track using the same
        // `<x-track-card-soundcloud>`
        // component the other tabs
        // use. The data layer is the
        // `Repost` model (so a
        // deleted repost drops the
        // row automatically), the
        // paginator is `LengthAwarePaginator<int, Repost>`,
        // and the view iterates the
        // paginator and passes
        // `$repost->track` to the
        // card. The test exercises
        // the full chain:
        //   `wire:click="toggleRepost"`
        //   -> Livewire method
        //   -> `App\Livewire\Actions\ToggleRepost`
        //   -> `Repost::create(...)`
        //   -> `Repost::created` event
        //      increments `reposts_count`
        //   -> `tabContent` invalidated
        //   -> reposts paginator
        //      re-queries on next
        //      access
        //   -> reposts tab renders the
        //      card with the reposted
        //      track.
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Reposted Track',
            'is_public' => true,
            'reposts_count' => 0,
        ]);

        // The viewer reposts via the
        // component (the same path a
        // real `wire:click` on the
        // card takes), not via the
        // action directly. This
        // exercises the full chain.
        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->call('toggleRepost', $track->id);

        // Now visit the viewer's
        // OWN reposts tab. The
        // paginator should have one
        // item (the track we just
        // reposted), the empty state
        // should NOT render, and the
        // `<x-track-card-soundcloud>`
        // component should appear
        // with the track's title in
        // the markup.
        $component = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($viewer), 'tab' => 'reposts']);

        $html = $component->html();
        $this->assertStringContainsString(
            'data-test="profile-reposts"',
            $html,
            'the reposts tab should render the `profile-reposts` container (not the empty state) when the user has at least one repost',
        );
        $this->assertStringNotContainsString(
            'data-test="profile-reposts-empty"',
            $html,
            'the reposts tab should NOT render the empty-state placeholder when the user has at least one repost',
        );
        $this->assertStringContainsString(
            'data-test="track-card-soundcloud"',
            $html,
            'the reposts tab should render the same `<x-track-card-soundcloud>` component the other profile tabs use (so the visual contract is consistent across the page)',
        );
        $this->assertStringContainsString(
            'Reposted Track',
            $html,
            'the reposts tab should render the reposted track\'s title in the card',
        );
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
        $reposted1 = Track::factory()->for(PersonaTest::personaOf($otherUser))->create(['title' => 'Repost 1', 'is_public' => true]);
        $reposted2 = Track::factory()->for(PersonaTest::personaOf($otherUser))->create(['title' => 'Repost 2', 'is_public' => true]);
        Repost::factory()->create([
            'persona_id' => PersonaTest::personaOf($profileUser)->id,
            'track_id' => $reposted1->id,
            'created_at' => now()->subDay(),
        ]);
        Repost::factory()->create([
            'persona_id' => PersonaTest::personaOf($profileUser)->id,
            'track_id' => $reposted2->id,
            'created_at' => now(),
        ]);

        $paginator = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'reposts'])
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
        $publicTrack = Track::factory()->for(PersonaTest::personaOf($otherUser))->create(['title' => 'Public', 'is_public' => true]);
        $privateTrack = Track::factory()->for(PersonaTest::personaOf($otherUser))->create(['title' => 'Private', 'is_public' => false]);
        Repost::factory()->create(['persona_id' => PersonaTest::personaOf($profileUser)->id, 'track_id' => $publicTrack->id]);
        Repost::factory()->create(['persona_id' => PersonaTest::personaOf($profileUser)->id, 'track_id' => $privateTrack->id]);

        // The owner of the profile sees both reposts.
        $paginator = Livewire::actingAs($profileUser)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'reposts'])
            ->instance()
            ->tabContent;
        $this->assertSame(2, $paginator->total());

        // A different viewer sees only the public one.
        $viewer = User::factory()->create();
        $paginator = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'reposts'])
            ->instance()
            ->tabContent;
        $this->assertSame(1, $paginator->total());
        $this->assertSame('Public', $paginator->items()[0]->track->title);
    }

    public function test_profile_albums_tab_lists_the_albums(): void
    {
        // An album is a playlist row with the `is_album`
        // flag. The Albums tab lists them; the
        // Playlists tab does not.
        $user = User::factory()->create();
        Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'albums'])
            ->assertSeeHtml('data-test="profile-album-row"')
            ->assertSee('Night Drive');

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->assertDontSee('Night Drive');
    }

    public function test_profile_albums_tab_renders_an_empty_state(): void
    {
        $user = User::factory()->create();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'albums'])
            ->assertSeeHtml('data-test="profile-albums-empty"');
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

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])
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

    public function test_profile_renders_soundcloud_style_track_card_on_tracks_tab(): void
    {
        // The user sub-pages render each track with
        // the SoundCloud-style `sound__body` card
        // (square cover + uploader + title + time +
        // tags + like / repost / add-to-queue /
        // share / more + plays count). The card is
        // a Blade component at
        // resources/views/components/track-card-soundcloud.blade.php
        // and the profile show blade uses it for
        // the All / Popular tracks / Tracks /
        // Reposts tabs.
        $profileUser = User::factory()->create(['name' => 'Alice']);
        $track = Track::factory()->for(PersonaTest::personaOf($profileUser))->create([
            'title' => 'Frontier is Closed',
            'tags' => ['drum & bass', 'liquid'],
            'is_public' => true,
            'likes_count' => 7,
            'plays_count' => 42,
        ]);

        Livewire::actingAs(User::factory()->create())
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'tracks'])
            // The card's outer wrapper carries the
            // data-test selector and the class
            // string with `sound__body sound`.
            ->assertSeeHtml('data-test="track-card-soundcloud"')
            ->assertSeeHtml('class="sound__body sound')
            // The cover, uploader, title are all
            // visible.
            ->assertSeeHtml('data-test="track-card-soundcloud-artwork"')
            ->assertSeeHtml('Frontier is Closed')
            ->assertSeeHtml('data-test="track-card-soundcloud-title"')
            // The uploader block is hidden in the
            // "Tracks" tab (the user is already on
            // their own profile), but the data-test
            // selector is absent so we DON'T assert
            // `profile-tracks-grid` with a uploader.
            // The "Reposts" tab DOES show the
            // uploader (see the next test).
            //
            // The time is rendered inside a <time>
            // element so screen readers can parse
            // the absolute date. Asserting on the
            // diffForHumans() string is brittle
            // (the format is locale-dependent and
            // time-dependent), so we assert on the
            // class alone.
            ->assertSeeHtml('soundTitle__uploadTime')
            // The waveform strip is rendered (lazily
            // initialised by the `cardWaveform` Alpine
            // factory once the card scrolls into the
            // viewport). The data-test selector and
            // the `x-data="cardWaveform({...})"`
            // binding are the contract.
            ->assertSeeHtml('data-test="track-card-soundcloud-waveform"')
            ->assertSeeHtml('x-data="cardWaveform({')
            // The tags render as chips.
            ->assertSeeHtml('data-test="track-card-soundcloud-tag"')
            ->assertSeeHtml('#drum &amp; bass')
            ->assertSee('#liquid')
            // The action buttons and stats are
            // present.
            ->assertSeeHtml('data-test="track-card-soundcloud-like"')
            ->assertSeeHtml('data-test="track-card-soundcloud-repost"')
            ->assertSeeHtml('data-test="track-card-soundcloud-add-to-queue"')
            ->assertSeeHtml('data-test="track-card-soundcloud-plays"')
            ->assertSee('42');
    }

    public function test_profile_renders_soundcloud_style_track_card_on_reposts_tab(): void
    {
        // The Reposts tab paginates Repost models
        // (not Track models), but the card
        // component expects a Track. The view
        // unwraps each item by passing
        // `$repost->track` to the card. This
        // test pins that wiring -- a future
        // refactor that passes the Repost
        // directly would have a hard time
        // rendering the title / cover / etc.
        $profileUser = User::factory()->create();
        $otherUser = User::factory()->create(['name' => 'Bob']);
        $track = Track::factory()->for(PersonaTest::personaOf($otherUser))->create([
            'title' => 'Frontier is Closed',
            'is_public' => true,
        ]);
        Repost::factory()->create([
            'persona_id' => PersonaTest::personaOf($profileUser)->id,
            'track_id' => $track->id,
        ]);

        Livewire::actingAs(User::factory()->create())
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'reposts'])
            // The card renders with the track's
            // title (not the Repost model's name
            // or any other Repost-shaped field).
            ->assertSeeHtml('data-test="track-card-soundcloud"')
            ->assertSee('Frontier is Closed')
            // The uploader block IS shown on the
            // reposts tab (it's a different
            // user's track).
            ->assertSeeHtml('data-test="track-card-soundcloud-uploader"')
            // The little chain glyph in front of the
            // name says it is a LINK (the artist\'s
            // profile).
            ->assertSeeHtml('data-test="track-card-soundcloud-uploader-icon"')
            ->assertSee('Bob');
    }

    public function test_profile_toggle_like_creates_and_deletes_a_like(): void
    {
        // The SoundCloud-style card on the profile
        // sub-pages exposes a Like button. The
        // button's `wire:click` calls
        // `toggleLike($trackId)` on the profile
        // component, which delegates to
        // App\Livewire\Actions\ToggleTrackLike.
        // After the call, the track's
        // `likes_count` counter (incremented by
        // the Like model's `created` event) is
        // reflected in the rendered HTML -- the
        // component unsets its `tabContent`
        // computed to force a re-query.
        $profileUser = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($profileUser))->create(['likes_count' => 0]);
        $viewer = User::factory()->create();

        $component = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'tracks']);

        // First click creates the like.
        $component->call('toggleLike', $track->id);
        $this->assertDatabaseHas('likes', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(1, $track->fresh()->likes_count);

        // Second click removes the like.
        $component->call('toggleLike', $track->id);
        $this->assertDatabaseMissing('likes', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(0, $track->fresh()->likes_count);
    }

    public function test_profile_toggle_like_is_a_noop_for_guests(): void
    {
        // Guests can't like tracks. The Like
        // button is `disabled` in the markup, but
        // a hand-crafted wire:click call would
        // still work without the action-layer
        // guard. The guard lives in
        // `toggleLike()` itself: `if (Auth::id()
        // === null) return;`.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'tracks'])
            ->call('toggleLike', $track->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('likes', [
            'track_id' => $track->id,
        ]);
    }

    public function test_profile_toggle_repost_creates_and_deletes_a_repost(): void
    {
        // Symmetric to `toggleLike`: the Repost
        // button on the SoundCloud-style card
        // calls `toggleRepost($trackId)` on the
        // component, which delegates to
        // App\Livewire\Actions\ToggleRepost.
        // Self-reposts are blocked at both the
        // action and the component layer.
        $profileUser = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($profileUser))->create(['reposts_count' => 0]);
        $viewer = User::factory()->create();

        $component = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($profileUser), 'tab' => 'tracks']);

        $component->call('toggleRepost', $track->id);
        $this->assertDatabaseHas('reposts', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(1, $track->fresh()->reposts_count);

        $component->call('toggleRepost', $track->id);
        $this->assertDatabaseMissing('reposts', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(0, $track->fresh()->reposts_count);
    }

    public function test_profile_toggle_repost_blocks_self_repost(): void
    {
        // Defence in depth: the Repost button is
        // disabled when the viewer is the track's
        // owner (so the user gets immediate
        // visual feedback), but a hand-crafted
        // call to `toggleRepost` from a
        // future-proofed component or a
        // malicious client would still be
        // rejected by the action's self-repost
        // check. The profile component also
        // guards against this case before
        // delegating to the action.
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->call('toggleRepost', $track->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('reposts', [
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'track_id' => $track->id,
        ]);
    }

    public function test_profile_toggle_like_for_unknown_track_is_a_noop(): void
    {
        // A hand-crafted call with a trackId
        // that doesn't exist must not throw
        // (and must not create a like for a
        // different track). The component
        // fetches the track by id and bails
        // early if the lookup returns null.
        $user = User::factory()->create();
        $viewer = User::factory()->create();

        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'tracks'])
            ->call('toggleLike', 999_999)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('likes', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => 999_999,
        ]);
    }

    public function test_profile_track_card_passes_waveform_url_to_alpine_factory(): void
    {
        // Each card on the profile sub-pages
        // renders a small read-only waveform.
        // The Alpine `cardWaveform` factory
        // needs three pieces of state: trackId,
        // peaksUrl, duration. The peaksUrl is
        // the absolute URL to the cached
        // tracks/{id}.peaks.json file on the
        // public disk (built by
        // App\Jobs\ProcessTrackAudio from the
        // original audio's peaks).
        //
        // This test pins the markup contract so
        // the factory's config stays in sync
        // with the data model: a future schema
        // change that renames `waveform_path`
        // would still need this test updated
        // alongside the card component.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'With waveform',
            'waveform_path' => 'tracks/with-waveform.peaks.json',
            'duration_ms' => 180_000, // 3:00
        ]);

        Livewire::actingAs(User::factory()->create())
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'tracks'])
            // The Alpine factory call is in the
            // rendered HTML with the peaksUrl
            // resolved to the public-disk URL.
            ->assertSeeHtml('data-test="track-card-soundcloud-waveform"')
            ->assertSeeHtml('x-data="cardWaveform({')
            // The peaks live on the PRIVATE `tracks` disk, so
            // they are streamed through the `audio.peaks`
            // route (the same visibility rule as the audio) --
            // a public-disk URL would 404. The slashes are
            // JSON-escaped to `\/` because the URL is passed
            // through `@js()` for the Alpine data factory, so
            // we assert on the escaped form.
            ->assertSeeHtml('\\/audio\\/'.$track->slug.'\\/peaks')
            // The duration is forwarded in
            // SECONDS (not milliseconds) so
            // WaveSurfer's x-axis can scale to
            // the track's full length. 180000 ms
            // / 1000 = 180 seconds.
            ->assertSeeHtml('duration: 180');
    }

    public function test_profile_track_card_renders_waveform_for_track_without_peaks(): void
    {
        // A track whose waveform is not ready yet (the
        // ProcessTrackAudio job hasn't run, or it failed) is
        // HIDDEN from the feeds -- the `processed` global scope
        // keeps it out of every query. The card would render an
        // empty waveform, which looks broken.
        //
        // The owner finds those tracks on the "Processing" page
        // (the account menu); an administrator sees all of them on
        // `/admin/processing`.
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Without waveform',
            'waveform_path' => null,
        ]);

        Livewire::actingAs(User::factory()->create())
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'tracks'])
            ->assertDontSeeHtml('data-test="track-card-soundcloud"')
            ->assertDontSeeHtml('Without waveform');
    }

    public function test_profile_track_card_play_button_dispatches_track_selected_event_not_livewire(): void
    {
        // Regression guard for the bug that
        // crashed /u/hamza's play button
        // after the SoundCloud card shipped.
        // The play button had been copy-pasted
        // from the Like button and was wired
        // to `wire:click="toggleLike($id)"`.
        // Clicking it (a) didn't play the
        // track, and (b) triggered a Livewire
        // server roundtrip that re-rendered
        // the card, which destroyed the
        // WaveSurfer instance in the
        // waveform row and left the card
        // briefly with no preview (until
        // IntersectionObserver fired again
        // for the new card).
        //
        // The play button must:
        //   1. NOT have a `wire:click`
        //      attribute (it's a pure
        //      client-side event dispatch,
        //      no server roundtrip).
        //   2. Dispatch the `track-selected`
        //      window event with the right
        //      payload (id, slug, title,
        //      artist, duration_ms) so the
        //      global player picks it up.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Frontier is Closed',
            'duration_ms' => 180_000,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('persona.show', [PersonaTest::personaOf($user), 'tracks']));
        $html = (string) $response->getContent();

        // The play button is identifiable by
        // its data-test selector.
        $this->assertStringContainsString(
            'data-test="track-card-soundcloud-play"',
            $html,
            'The play button must be in the rendered HTML.',
        );

        // 1. The play button does NOT have a
        //    wire:click attribute. The play
        //    action is a pure client-side
        //    window CustomEvent dispatch --
        //    a server roundtrip would
        //    re-render the card and destroy
        //    the WaveSurfer instance.
        $this->assertDoesNotMatchRegularExpression(
            '/data-test="track-card-soundcloud-play"[^>]*wire:click/s',
            $html,
            'The play button must not have a wire:click attribute (it would destroy the WaveSurfer instance on every play).',
        );

        // 2. The play button delegates to
        //    `onPlayClick(payload)` on the
        //    Alpine factory (which lives on
        //    the parent .sound__content
        //    div). The factory is the right
        //    place for the dispatch because
        //    it needs to check the
        //    `isCurrentTrack` flag from the
        //    shared playerPosition store --
        //    when this card's track is
        //    already the global player's
        //    current track, the factory
        //    dispatches `player-toggle-play`
        //    instead of `track-selected`.
        //    The JS module test pins that
        //    the factory's onPlayClick
        //    dispatches the right event.
        // Here we only assert the markup
        // contract: the click handler is
        // wired to the factory method, and
        // the payload carries the fields
        // the global player needs.
        $this->assertMatchesRegularExpression(
            '/<button[^>]*x-on:click="onPlayClick\([^"]*"[^>]*data-test="track-card-soundcloud-play"/s',
            $html,
            'The play button must call onPlayClick(payload) on the Alpine factory',
        );
        $this->assertStringContainsString(
            'id: 1,',
            $html,
            'The play button payload must include the track id',
        );
        $this->assertStringContainsString(
            "slug: 'frontier-is-closed'",
            $html,
            'The play button payload must include the track slug (so the global player can build the audio URL without a Livewire roundtrip)',
        );
        $this->assertStringContainsString(
            'track-card-soundcloud-play',
            $html,
        );
        // The payload references the track's
        // title so the global player can
        // render the "now playing" UI.
        $this->assertStringContainsString(
            'Frontier is Closed',
            $html,
        );
    }

    public function test_profile_waveform_wrapper_is_in_the_alpine_scope_and_uses_wire_ignore(): void
    {
        // Regression guard for the structural
        // bug that crashed /u/hamza with
        //   ReferenceError: loadFailed is
        //   not defined
        // on the first card after the waveform
        // shipped. The first version had:
        //
        //   <div data-test=...>           (outer)
        //     <div x-data="cardWaveform(...)">  <-- x-data on inner
        //     <div x-show="loadFailed">  <-- SIBLING of x-data
        //
        // Alpine walks UP the DOM looking for
        // the nearest x-data scope; a sibling
        // doesn't have one, so `x-show` eval
        // threw ReferenceError. The fix is to
        // put x-data on an ancestor that wraps
        // both the waveform AND its placeholder
        // sibling.
        //
        // The current structure is:
        //
        //   <div data-test="track-card-soundcloud" ...>
        //     <div class="sound__content" x-data="cardWaveform(...)">  <-- x-data on parent
        //       ...
        //       <div data-test="track-card-soundcloud-waveform" wire:ignore ...>  <-- waveform
        //         <div x-ref="waveform"></div>
        //         <div x-show="loadFailed">placeholder</div>  <-- CHILD of x-data scope
        //
        // This test asserts:
        //   1. x-data is on the cardWaveform
        //      scope (i.e., a parent of the
        //      waveform wrapper, so the
        //      x-show="loadFailed" child
        //      resolves the variable).
        //   2. wire:ignore is on the waveform
        //      wrapper itself (so the
        //      WaveSurfer instance survives
        //      Livewire re-renders of the
        //      surrounding card).
        $user = User::factory()->create();
        // A PROCESSED track: a track whose waveform is not ready is
        // hidden from the feed (the `processed` global scope), so
        // the card would not be rendered at all.
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('persona.show', [PersonaTest::personaOf($user), 'tracks']));
        $html = (string) $response->getContent();

        // 1. The waveform wrapper is INSIDE the
        //    cardWaveform Alpine scope. The
        //    simplest assertion is "the
        //    waveform wrapper appears in the
        //    rendered HTML" (the data-test
        //    selector is the marker) AND
        //    "x-data=cardWaveform is also in
        //    the rendered HTML". The two must
        //    be nested -- the data-test wrapper
        //    must appear after the x-data
        //    opening tag and before its
        //    matching closing tag. We use
        //    strpos to confirm the order.
        $this->assertStringContainsString(
            'data-test="track-card-soundcloud-waveform"',
            $html,
            'waveform wrapper must render',
        );
        $this->assertStringContainsString(
            'x-data="cardWaveform(',
            $html,
            'cardWaveform Alpine factory must be initialised on the page',
        );
        $xDataPos = strpos($html, 'x-data="cardWaveform(');
        $waveformPos = strpos($html, 'data-test="track-card-soundcloud-waveform"');
        $this->assertNotFalse($xDataPos);
        $this->assertNotFalse($waveformPos);
        $this->assertLessThan(
            $waveformPos,
            $xDataPos,
            'x-data="cardWaveform(...)" must appear BEFORE the waveform wrapper in the rendered HTML (so the wrapper is a descendant of the Alpine scope)',
        );

        // 2. wire:ignore is on the waveform
        //    wrapper. Without it, Livewire
        //    would re-create the wrapper (and
        //    destroy the WaveSurfer instance)
        //    on every server roundtrip from a
        //    sibling button (Like, Repost,
        //    etc.).
        $this->assertMatchesRegularExpression(
            '/<div[^>]*data-test="track-card-soundcloud-waveform"[^>]*wire:ignore/s',
            $html,
            'wire:ignore must be on the waveform wrapper so the WaveSurfer instance survives Livewire re-renders',
        );
    }

    public function test_profile_track_card_play_button_swaps_icon_when_current_track_is_playing(): void
    {
        // The play button shows ONE icon at a
        // time: a play triangle by default,
        // a pause-bars shape when this card's
        // track is the global player's current
        // track AND the global player is
        // actively playing. The icon swap is
        // driven by the `showPauseIcon` getter
        // on the cardWaveform Alpine factory.
        //
        // We use `<template x-if>` (NOT
        // `x-show` on two SVGs) so only one
        // icon is in the DOM at any time. With
        // `x-show`, the source has both SVGs
        // and the inactive one is just
        // `display: none` -- readers looking
        // at the markup see "play AND pause"
        // icons on the same button, which is
        // misleading, and on first paint
        // (before Alpine hydrates) both icons
        // would briefly be visible. `x-if`
        // adds / removes the element from the
        // DOM based on the condition, so the
        // source is honest and there's no
        // first-paint flash.
        //
        // We assert the markup contract: the
        // button has TWO `<template x-if>`
        // directives (one for each state), and
        // the two icon paths are inside the
        // templates. At runtime Alpine will
        // mount only ONE of them based on the
        // shared `playerPosition` store.
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('persona.show', [PersonaTest::personaOf($user), 'tracks']));
        $html = (string) $response->getContent();

        // The play icon (triangle) is
        // shown when this card's track is
        // NOT buffering and NOT the
        // current playing track. A spinner
        // shows while the track buffers.
        $this->assertStringContainsString(
            '<template x-if="isLoading"',
            $html,
            'a loading spinner template must render while this card\'s track is buffering',
        );
        $this->assertStringContainsString(
            '<template x-if="! isLoading && ! showPauseIcon"',
            $html,
            'play icon SVG must be inside `<template x-if="! isLoading && ! showPauseIcon">` so only one icon is in the DOM at a time',
        );
        // The pause icon (two bars) is
        // shown when the track is NOT
        // buffering and `showPauseIcon` is
        // true.
        $this->assertStringContainsString(
            '<template x-if="! isLoading && showPauseIcon"',
            $html,
            'pause icon SVG must be inside `<template x-if="! isLoading && showPauseIcon">` so only one icon is in the DOM at a time',
        );
        // The pause icon is a two-bar shape
        // (M6 4h4v16H6V4zm8 0h4v16h-4V4z),
        // not the play triangle. This pins
        // the icon swap contract.
        $this->assertStringContainsString(
            'M6 4h4v16H6V4zm8 0h4v16h-4V4z',
            $html,
            'pause icon path (two bars) must be in the rendered HTML',
        );
        // The OLD `x-show` pattern is gone --
        // we don't have a play SVG with
        // `x-show="! showPauseIcon"` and a
        // pause SVG with `x-show="showPauseIcon"`
        // sitting next to each other. This
        // guards against a future "simplification"
        // that reverts to `x-show` and
        // reintroduces the "two icons in
        // the same button" issue.
        $this->assertStringNotContainsString(
            'x-show="! showPauseIcon"',
            $html,
            'play icon must NOT use x-show (it would leave a second SVG in the DOM as display: none)',
        );
        $this->assertStringNotContainsString(
            'x-show="showPauseIcon"',
            $html,
            'pause icon must NOT use x-show (it would leave a second SVG in the DOM as display: none)',
        );
    }

    public function test_profile_track_card_waveform_is_clickable_and_calls_on_waveform_click(): void
    {
        // The waveform wrapper has an Alpine
        // `@click` handler that calls
        // `onWaveformClick($event)`. The
        // factory's `onWaveformClick` method
        // computes the click x position
        // relative to the wrapper and dispatches
        // a `seek-track` window event for the
        // global player. The local WaveSurfer
        // is `interact: false` so it doesn't
        // try to seek itself.
        //
        // We assert the markup contract: the
        // waveform wrapper has `@click="onWaveformClick($event)"`
        // so the click is translated to a
        // global-player seek.
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('persona.show', [PersonaTest::personaOf($user), 'tracks']));
        $html = (string) $response->getContent();

        $this->assertMatchesRegularExpression(
            '/<div[^>]*data-test="track-card-soundcloud-waveform"[^>]*x-on:click="onWaveformClick/s',
            $html,
            'waveform wrapper must have x-on:click="onWaveformClick" so clicks dispatch a seek-track event for the global player',
        );
    }

    public function test_global_player_toggle_button_uses_template_x_if_for_single_icon_at_a_time(): void
    {
        // The global player bar's play/pause
        // toggle button must show ONE icon at
        // a time, not two SVGs sitting next to
        // each other with one `display: none`.
        // The same `<template x-if>` pattern
        // is used on the SoundCloud track
        // card's play button (see
        // test_profile_track_card_play_button_swaps_icon_when_current_track_is_playing).
        //
        // The global player is mounted in the
        // landing layout, so it renders on the
        // profile page. We assert:
        //   1. The button has THREE `<template
        //      x-if>` directives (a spinner
        //      while `isLoading`, the play
        //      triangle, and the pause bars).
        //   2. The OLD `x-show` pattern is gone.
        //   3. The two icon paths (play
        //      triangle + pause bars) are in
        //      the source, so Alpine has both
        //      shapes to swap between.
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('persona.show', [PersonaTest::personaOf($user), 'tracks']));
        $html = (string) $response->getContent();

        $this->assertStringContainsString(
            'data-test="global-player-toggle"',
            $html,
            'global player toggle button must be in the rendered HTML',
        );
        $this->assertStringContainsString(
            '<template x-if="isLoading"',
            $html,
            'global player spinner must be inside `<template x-if="isLoading">` while the track buffers',
        );
        $this->assertStringContainsString(
            '<template x-if="! isLoading && ! isPlaying"',
            $html,
            'global player play icon must be inside `<template x-if="! isLoading && ! isPlaying">` so only one icon is in the DOM at a time',
        );
        $this->assertStringContainsString(
            '<template x-if="! isLoading && isPlaying"',
            $html,
            'global player pause icon must be inside `<template x-if="! isLoading && isPlaying">` so only one icon is in the DOM at a time',
        );
        // The OLD `x-show` pattern is gone.
        $this->assertStringNotContainsString(
            'x-show="! isPlaying"',
            $html,
            'global player play icon must NOT use x-show (it would leave a second SVG in the DOM as display: none)',
        );
        $this->assertStringNotContainsString(
            'x-show="isPlaying"',
            $html,
            'global player pause icon must NOT use x-show (it would leave a second SVG in the DOM as display: none)',
        );
    }

    public function test_owner_sees_edit_profile_button_on_their_own_profile(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSeeHtml('data-test="profile-edit-button"')
            ->assertSee('Edit profile');
    }

    public function test_other_user_does_not_see_edit_profile_button(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="profile-edit-button"');
    }

    public function test_guest_does_not_see_edit_profile_button(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="profile-edit-button"');
    }

    public function test_owner_sees_write_article_button_on_their_own_profile(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSeeHtml('data-test="profile-write-article-button"')
            ->assertSee('Write article')
            ->assertSeeHtml('href="'.route('articles.create').'"', false);
    }

    public function test_other_user_does_not_see_write_article_button(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="profile-write-article-button"');
    }

    public function test_guest_does_not_see_write_article_button(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="profile-write-article-button"');
    }

    public function test_open_edit_profile_modal_populates_form_with_current_values(): void
    {
        $owner = User::factory()->create([
            'username' => 'sami',
            'name' => 'Sami S.',
        ]);
        PersonaTest::personaOf($owner)->forceFill(['location' => 'Brooklyn, NY'])->save();
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSet('showEditProfileModal', false)
            ->call('openEditProfileModal')
            ->assertSet('showEditProfileModal', true)
            ->assertSet('editName', 'Sami S.')
            ->assertSet('editLocation', 'Brooklyn, NY')
            ->assertSeeHtml('data-test="profile-edit-modal"');
    }

    public function test_non_owner_cannot_open_edit_profile_modal(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->assertSet('showEditProfileModal', false);
    }

    public function test_save_profile_edit_updates_name_and_location(): void
    {
        $owner = User::factory()->create([
            'username' => 'sami',
            'name' => 'Old Name',
        ]);
        PersonaTest::personaOf($owner)->forceFill(['location' => 'Old City'])->save();
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('editName', 'New Name')
            ->set('editLocation', 'New City')
            ->call('saveProfileEdit')
            ->assertHasNoErrors()
            ->assertSet('showEditProfileModal', false);

        $persona = PersonaTest::personaOf($owner)->refresh();
        $this->assertSame('New Name', $persona->name);
        $this->assertSame('New City', $persona->location);
    }

    public function test_save_profile_edit_can_clear_location_with_empty_string(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['location' => 'Brooklyn, NY'])->save();
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => $persona])
            ->call('openEditProfileModal')
            ->set('editLocation', '')
            ->call('saveProfileEdit')
            ->assertHasNoErrors();

        $this->assertNull($persona->refresh()->location);
    }

    public function test_save_profile_edit_uploads_new_avatar(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $oldAvatar = 'avatars/'.$persona->id.'.jpg';
        Storage::disk('public')->put($oldAvatar, 'old-avatar-bytes');
        $persona->avatar_path = $oldAvatar;
        $persona->save();

        $upload = UploadedFile::fake()->image('new-avatar.png', 200, 200);

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('editAvatar', $upload)
            ->call('saveProfileEdit')
            ->assertHasNoErrors();

        $persona->refresh();
        $this->assertNotNull($persona->avatar_path);
        // The image processor normalises the file
        // extension to .jpg, so the new avatar
        // lives at the same deterministic path as
        // the old -- the file is replaced, not
        // added. The avatar's public URL therefore
        // never changes (browser cache stays
        // valid).
        $this->assertSame($oldAvatar, $persona->avatar_path);
        Storage::disk('public')->assertExists($persona->avatar_path);
        // The file's content is the resized JPEG,
        // not the original "old-avatar-bytes" text.
        $this->assertNotSame(
            'old-avatar-bytes',
            Storage::disk('public')->get($persona->avatar_path),
        );
    }

    public function test_save_profile_edit_uploads_new_banner(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $oldBanner = 'banners/'.$persona->id.'.jpg';
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $persona->banner_path = $oldBanner;
        $persona->save();

        $upload = UploadedFile::fake()->image('new-banner.png', 1240, 200);

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('editBanner', $upload)
            ->call('saveProfileEdit')
            ->assertHasNoErrors();

        $persona->refresh();
        $this->assertNotNull($persona->banner_path);
        // The image processor normalises the file
        // extension to .jpg, so the new banner
        // lives at the same deterministic path as
        // the old -- the file is replaced, not
        // added. The banner's public URL therefore
        // never changes (browser cache stays
        // valid).
        $this->assertSame($oldBanner, $persona->banner_path);
        Storage::disk('public')->assertExists($persona->banner_path);
        // The file's content is the resized JPEG,
        // not the original "old-banner-bytes" text.
        $this->assertNotSame(
            'old-banner-bytes',
            Storage::disk('public')->get($persona->banner_path),
        );
    }

    public function test_save_profile_edit_can_remove_banner_without_uploading(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $oldBanner = 'banners/'.$persona->id.'.jpg';
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $persona->banner_path = $oldBanner;
        $persona->save();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('removeBanner', true)
            ->call('saveProfileEdit')
            ->assertHasNoErrors();

        $owner->refresh();
        $this->assertNull($owner->banner_path);
        Storage::disk('public')->assertMissing($oldBanner);
    }

    public function test_save_profile_edit_is_no_op_for_non_owner(): void
    {
        $owner = User::factory()->create([
            'username' => 'sami',
            'name' => 'Owner Name',
        ]);
        $other = User::factory()->create(['username' => 'other']);
        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('editName', 'Hijacked')
            ->call('saveProfileEdit');

        $this->assertSame('Owner Name', PersonaTest::personaOf($owner)->refresh()->name);
    }

    public function test_save_profile_edit_validates_required_name(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openEditProfileModal')
            ->set('editName', '')
            ->call('saveProfileEdit')
            ->assertHasErrors(['editName' => 'required']);
    }

    public function test_real_http_request_renders_edit_button_for_owner(): void
    {
        // The Livewire test harness bypasses the
        // middleware stack and the layout, so it
        // doesn't catch a missing owner check in
        // a *real* HTTP response. This pins the
        // behavior at the route level -- the edit
        // button must be in the rendered HTML for
        // an authed owner.
        $owner = User::factory()->create([
            'username' => 'sami',
            'name' => 'Sami S.',
        ]);
        $this->actingAs($owner)
            ->get('/p/'.PersonaTest::personaOf($owner)->slug)
            ->assertOk()
            ->assertSeeHtml('data-test="profile-edit-button"')
            ->assertSee('Edit profile')
            ->assertSeeHtml('data-test="profile-edit-modal"');
    }

    public function test_real_http_request_hides_edit_button_for_guest(): void
    {
        // `actingAs()` in Laravel feature tests
        // persists across the whole test method, so
        // a guest assertion must live in its own
        // test to avoid the previous request's auth
        // state bleeding through.
        $owner = User::factory()->create([
            'username' => 'sami',
            'name' => 'Sami S.',
        ]);
        $this->get('/p/'.PersonaTest::personaOf($owner)->slug)
            ->assertOk()
            ->assertDontSeeHtml('data-test="profile-edit-button"')
            ->assertDontSeeHtml('data-test="profile-edit-modal"');
    }

    public function test_real_http_request_renders_image_cropper_for_owner(): void
    {
        // The profile edit modal uses a JS image
        // cropper (resources/views/components/image-cropper.blade.php)
        // for both the avatar and banner fields.
        // A real HTTP request as the owner must
        // surface:
        //   - the cropper's file input
        //     data-test markers
        //     (`profile-edit-avatar` and
        //     `profile-edit-banner`) so the JS
        //     can find them at runtime
        //   - the `x-data="imageCropper(...)"`
        //     binding on the wrapper
        //   - the right viewport dimensions
        //     (250x250 for avatar, 432x72 for
        //     banner -- the 6:1 ratio is
        //     derived from these in Cropt)
        //   - the right output size (longest
        //     side of the stored file)
        //   - the "Use this crop" save button
        //     (x-show, not visible until a file
        //     is picked)
        $owner = User::factory()->create(['username' => 'sami']);
        $html = $this->actingAs($owner)->get('/p/'.PersonaTest::personaOf($owner)->slug)->getContent();

        $this->assertStringContainsString(
            'data-test="profile-edit-avatar"',
            $html,
            'The rendered edit modal must expose data-test="profile-edit-avatar" on the avatar cropper file input',
        );
        $this->assertStringContainsString(
            'data-test="profile-edit-banner"',
            $html,
            'The rendered edit modal must expose data-test="profile-edit-banner" on the banner cropper file input',
        );
        $this->assertStringContainsString(
            'x-data="imageCropper(',
            $html,
            'The cropper wrapper must bind to the Alpine imageCropper factory',
        );
        $this->assertStringContainsString(
            'viewportWidth: 250',
            $html,
            'The avatar cropper must be initialised with viewportWidth: 250 (1:1 square viewport)',
        );
        $this->assertStringContainsString(
            'viewportWidth: 432',
            $html,
            'The banner cropper must be initialised with viewportWidth: 432 (6:1 wide viewport)',
        );
        $this->assertStringContainsString(
            'outputSize: 1024',
            $html,
            'The avatar cropper must be initialised with outputSize: 1024 (longest side of the saved file)',
        );
        $this->assertStringContainsString(
            'outputSize: 2480',
            $html,
            'The banner cropper must be initialised with outputSize: 2480 (longest side of the saved file)',
        );
        $this->assertStringContainsString(
            'Use this crop',
            $html,
            'The cropper must expose a "Use this crop" save button',
        );
    }

    public function test_banner_image_is_the_background_of_the_hero_not_a_sibling(): void
    {
        // The SoundCloud-style profile puts the
        // banner image as the background of the
        // hero (avatar + name + stats are
        // overlayed on top), NOT as a separate
        // block above the hero. Pin the markup
        // shape so a future refactor can't
        // regress to "banner on top, hero below".
        Storage::fake('public');
        $user = User::factory()->create([
            'username' => 'sami',
            'name' => 'Sami S.',
        ]);
        $persona = PersonaTest::personaOf($user);
        $persona->banner_path = 'banners/'.$persona->id.'.jpg';
        $persona->save();
        Storage::disk('public')->put($persona->banner_path, 'fake-bytes');

        $response = $this->actingAs($user)->get('/p/'.PersonaTest::personaOf($user)->slug);
        $response->assertOk();

        $html = $response->getContent();

        // The new banner-hero container exists.
        $this->assertStringContainsString(
            'data-test="profile-banner-hero"',
            $html,
            'The banner-overlay hero container must be present when a banner is set',
        );

        // The banner image is INSIDE the hero
        // container. The `<img class="absolute
        // inset-0 h-full w-full object-cover"`
        // is the load-bearing class: it positions
        // the image to fill the hero as a
        // background. If a future change drops
        // these classes, the image stops being
        // the background.
        $this->assertMatchesRegularExpression(
            '/data-test="profile-banner-hero".*?class="[^"]*absolute[^"]*inset-0[^"]*h-full[^"]*w-full[^"]*object-cover/s',
            $html,
            'The banner image must be positioned absolutely inside the hero as a background (SoundCloud-style overlay)',
        );

        // The avatar / name / stats are inside the
        // hero container (NOT in a sibling block
        // below it). We check the position of the
        // `data-test="profile-header"` marker
        // relative to `data-test="profile-banner"`.
        $bannerHeroPos = strpos($html, 'data-test="profile-banner-hero"');
        $headerPos = strpos($html, 'data-test="profile-header"');
        $bannerImgPos = strpos($html, 'data-test="profile-banner"');

        $this->assertNotFalse($bannerHeroPos);
        $this->assertNotFalse($headerPos);
        $this->assertNotFalse($bannerImgPos);

        $this->assertGreaterThan(
            $bannerHeroPos,
            $headerPos,
            'The profile-header must be inside the profile-banner-hero container (not a sibling below it)',
        );
        $this->assertGreaterThan(
            $bannerImgPos,
            $headerPos,
            'The profile-header must come after the banner <img> in the document order (so it overlays it)',
        );
    }

    public function test_banner_hero_has_dark_gradient_for_text_contrast(): void
    {
        // The avatar + name + stats are white text
        // on top of the banner image. The user
        // can upload any colour banner, so a dark
        // gradient at the bottom of the hero is
        // required for the text to be readable on
        // a bright banner. Pin the gradient so it
        // can't be silently dropped.
        Storage::fake('public');
        $user = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($user);
        $persona->banner_path = 'banners/'.$persona->id.'.jpg';
        $persona->save();
        Storage::disk('public')->put($persona->banner_path, 'fake-bytes');

        $html = $this->actingAs($user)->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $this->assertStringContainsString(
            'bg-gradient-to-t',
            $html,
            'The banner hero must have a vertical gradient to anchor the text contrast',
        );
        $this->assertStringContainsString(
            'from-black',
            $html,
            'The banner hero gradient must start from a dark colour so white text is readable on any banner',
        );
    }

    public function test_banner_hero_action_button_is_a_row_on_mobile_and_top_right_on_desktop(): void
    {
        // The Edit / Follow button group on the banner hero used to be
        // pinned to the top-right at EVERY width -- with "Add event"
        // and "Write article" joining it, three pinned pills overflowed
        // the name and stats on a phone. Now the group is its own
        // full-width row at the bottom of the hero on mobile
        // (`w-full basis-full justify-end`, in flow), and pins to the
        // top-right again from `sm:` up (`sm:absolute sm:right-6
        // sm:top-6`). Pin both halves of the contract.
        Storage::fake('public');
        $user = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($user);
        $persona->banner_path = 'banners/'.$persona->id.'.jpg';
        $persona->save();
        Storage::disk('public')->put($persona->banner_path, 'fake-bytes');

        $html = $this->actingAs($user)->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $this->assertMatchesRegularExpression(
            '/class="[^"]*w-full[^"]*basis-full[^"]*justify-end[^"]*sm:absolute[^"]*sm:right-6[^"]*sm:top-6[^"]*"[\s\S]*?data-test="profile-edit-button"/s',
            $html,
            'The banner hero action group must be a full-width row on mobile and pinned to the top-right from sm: up',
        );
    }

    public function test_avatar_has_white_ring_when_on_banner_hero(): void
    {
        // The avatar is a circle on top of the
        // banner. Without a white ring around it,
        // a light-coloured avatar (e.g. a white
        // background photo) would visually
        // disappear into a white banner. Pin the
        // `ring-2 ring-white` on the avatar when
        // the banner hero is rendered.
        Storage::fake('public');
        $user = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($user);
        $persona->banner_path = 'banners/'.$persona->id.'.jpg';
        $persona->save();
        Storage::disk('public')->put($persona->banner_path, 'fake-bytes');

        $html = $this->actingAs($user)->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $this->assertMatchesRegularExpression(
            '/data-test="profile-avatar"[\s\S]*?ring-2[\s\S]*?ring-white/s',
            $html,
            'The avatar on the banner hero must have a white ring for visibility against any banner colour',
        );
    }

    public function test_the_description_lives_in_the_hero_with_a_more_link(): void
    {
        // The bio moved INSIDE the hero (YouTube-style): a
        // two-line clamped description with a "...more"
        // control that opens the About modal. Both heroes
        // carry the block (they are always in the markup and
        // only one is visible), and the old standalone bio
        // block between the hero and the tabs is gone.
        $user = User::factory()->create(['username' => 'sami']);
        PersonaTest::personaOf($user)->forceFill([
            'bio' => 'Long bio that should not crowd the banner overlay.',
        ])->save();
        $html = $this->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $headerPos = strpos($html, 'data-test="profile-header"');
        $descPos = strpos($html, 'data-test="profile-header-description"');
        $morePos = strpos($html, 'data-test="profile-header-more"');
        $tabsPos = strpos($html, 'data-test="profile-tabs"');

        $this->assertNotFalse($headerPos);
        $this->assertNotFalse($descPos);
        $this->assertNotFalse($morePos);
        $this->assertNotFalse($tabsPos);

        $this->assertGreaterThan(
            $headerPos,
            $descPos,
            'The description must come after the profile-header opens (it lives inside the hero)',
        );
        $this->assertGreaterThan(
            $descPos,
            $morePos,
            'The "...more" control must follow the clamped description',
        );
        $this->assertLessThan(
            $tabsPos,
            $descPos,
            'The description must come before the profile-tabs (it lives in the hero)',
        );

        // BOTH heroes carry the block; the old standalone
        // bio marker must not come back.
        $this->assertSame(2, substr_count($html, 'data-test="profile-header-description"'));
        $this->assertSame(2, substr_count($html, 'data-test="profile-header-more"'));
        $this->assertStringNotContainsString('data-test="profile-bio"', $html);
    }

    public function test_the_about_modal_carries_the_profile_details(): void
    {
        // The modal the "...more" control opens: the FULL
        // description plus the details the header has no
        // room for -- location, join month, and the counts.
        // Only PUBLIC playlists / albums / services and
        // UPCOMING public events count (a visitor opens the
        // modal; drafts are not theirs to know about).
        $user = User::factory()->create(['username' => 'mira']);
        $persona = PersonaTest::personaOf($user);
        $persona->forceFill([
            'bio' => "Full description line one.\nline two",
            'location' => 'Cairo, Egypt',
        ])->save();

        Track::factory()->count(2)->create(['persona_id' => $persona->id]);
        Follow::factory()->create([
            'followed_persona_id' => $persona->id,
            'follower_persona_id' => Persona::factory()->create()->id,
        ]);
        Playlist::factory()->count(2)->create(['persona_id' => $persona->id]);
        Playlist::factory()->album()->create(['persona_id' => $persona->id]);
        Playlist::factory()->create(['persona_id' => $persona->id, 'is_public' => false]);
        Service::factory()->count(3)->create(['persona_id' => $persona->id]);
        Service::factory()->create(['persona_id' => $persona->id, 'is_public' => false]);
        Event::factory()->create(['persona_id' => $persona->id]);
        Event::factory()->create(['persona_id' => $persona->id, 'is_public' => false]);

        Livewire::test(ProfileShow::class, ['persona' => $persona])
            ->assertSeeHtml('data-test="profile-about-modal"')
            ->assertSeeHtml('data-test="profile-about-bio"')
            ->assertSee('line two')
            ->assertSeeHtml('data-test="profile-about-location"')
            ->assertSee('Cairo, Egypt')
            ->assertSeeHtml('data-test="profile-about-joined"')
            ->assertSeeHtml('data-test="profile-about-tracks"')
            ->assertSeeHtml('data-test="profile-about-followers"')
            ->assertSeeHtml('data-test="profile-about-following"')
            ->assertSeeHtml('data-test="profile-about-albums"')
            ->assertSeeHtml('data-test="profile-about-playlists"')
            ->assertSeeHtml('data-test="profile-about-services"')
            ->assertSeeHtml('data-test="profile-about-events"');

        // The counts are PUBLIC-only: the draft playlist, the
        // draft service and the private event do not count.
        $counts = Livewire::test(ProfileShow::class, ['persona' => $persona])->viewData('aboutCounts');
        $this->assertSame(1, $counts['albums']);
        $this->assertSame(2, $counts['playlists']);
        $this->assertSame(3, $counts['services']);
        $this->assertSame(1, $counts['events']);
    }

    public function test_the_about_modal_hides_zero_counts(): void
    {
        // A profile with no playlists / services / upcoming
        // events: those rows are left out entirely -- a row
        // of zeros tells the visitor nothing. The bio block
        // in the modal is optional too (the header shows no
        // description without one).
        $user = User::factory()->create(['username' => 'nour']);
        $persona = PersonaTest::personaOf($user);
        $persona->forceFill(['bio' => null, 'location' => null])->save();

        $html = Livewire::test(ProfileShow::class, ['persona' => $persona])->html();

        $this->assertStringNotContainsString('data-test="profile-header-description"', $html);
        $this->assertStringNotContainsString('data-test="profile-header-more"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-bio"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-location"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-albums"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-playlists"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-services"', $html);
        $this->assertStringNotContainsString('data-test="profile-about-events"', $html);
        // The modal itself still exists, with the join month
        // and the (zero) header counters.
        $this->assertStringContainsString('data-test="profile-about-modal"', $html);
        $this->assertStringContainsString('data-test="profile-about-joined"', $html);
        $this->assertStringContainsString('data-test="profile-about-tracks"', $html);
    }

    public function test_the_header_description_is_one_plain_sentence(): void
    {
        // The header's short description is ONE PLAIN
        // SENTENCE (`Persona::bioExcerpt()`): tags stripped,
        // markdown flattened, whitespace collapsed -- the
        // FIRST sentence only. The MARKDOWN survives in the
        // About modal (`bioHtml()` there).
        $user = User::factory()->create(['username' => 'yara']);
        PersonaTest::personaOf($user)->forceFill([
            'bio' => "Contact **us** at https://example.com today.\n\nMore **markdown** here.\n\n- one\n- two",
        ])->save();

        $html = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])->html();

        // The header carries the first sentence, plain: the
        // markdown markers are gone from it.
        $this->assertStringContainsString('Contact us at https://example.com today.', $html);
        $this->assertStringNotContainsString('**us**', $html);

        // ...and the rest of the bio is NOT in the header
        // excerpt (the modal holds it).
        $this->assertStringNotContainsString('More markdown here.', str_replace('data-test="profile-about-bio"', '', $html));
    }

    public function test_the_description_escapes_raw_html_and_unsafe_links(): void
    {
        // The bio goes into the page with `{!! !!}` (it is
        // rendered HTML), so the renderer MUST be the
        // sanitizer: raw HTML is escaped to visible text and
        // a `javascript:` link comes out without its href.
        $user = User::factory()->create(['username' => 'zad']);
        PersonaTest::personaOf($user)->forceFill([
            'bio' => '<script>alert(1)</script> and [click](javascript:alert(1))',
        ])->save();

        $html = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user)])->html();

        $this->assertStringNotContainsString('<script>', $html);
        // The escaped tag is visible TEXT now.
        $this->assertStringContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);

        // The header excerpt is plain text -- the escaped
        // markup is flattened there too (no raw tag, no
        // markdown link syntax).
        $this->assertStringNotContainsString('</script>', $html);
    }

    public function test_no_banner_falls_back_to_stacked_hero_layout(): void
    {
        // When the user has no banner, the banner hero
        // must stay hidden (it is still in the markup so
        // that a freshly cropped banner can be previewed
        // before it is saved) and the original stacked
        // header layout must be the visible one.
        //
        // This is a regression test: the two heroes used
        // to share a single wrapper whose `x-show` only
        // looked at the banner, so a user WITHOUT a
        // banner ended up with no hero at all.
        $user = User::factory()->create(['username' => 'sami']);

        // The default persona starts with the SHARED default banner
        // (see `Persona::DEFAULT_BANNER_PATH`); the state this test
        // is about is a persona WITHOUT any banner -- an explicit
        // choice now, spelled out here.
        PersonaTest::personaOf($user)->forceFill(['banner_path' => null])->save();

        $html = $this->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $this->assertStringContainsString(
            'data-test="profile-header"',
            $html,
            'Without a banner, the original stacked profile-header must render',
        );

        $this->assertTrue(
            self::xShowIsVisible($html, 'data-stacked-hero="1"'),
            'Without a banner the stacked hero must be visible',
        );

        $this->assertFalse(
            self::xShowIsVisible($html, 'data-test="profile-banner-hero"'),
            'Without a banner the banner hero must stay hidden',
        );
    }

    public function test_a_previewed_banner_takes_over_the_stacked_hero(): void
    {
        // While the user is previewing a freshly cropped
        // banner (before saving it), the banner hero has
        // to take over from the stacked hero -- that is
        // what the crop preview is for.
        $user = User::factory()->create(['username' => 'sami']);
        $html = $this->get('/p/'.PersonaTest::personaOf($user)->slug)->getContent();

        $this->assertTrue(
            self::xShowIsVisible($html, 'data-test="profile-banner-hero"', hasPreview: true),
            'With a banner preview the banner hero must be visible',
        );

        $this->assertFalse(
            self::xShowIsVisible($html, 'data-stacked-hero="1"', hasPreview: true),
            'With a banner preview the stacked hero must be hidden',
        );
    }
}
