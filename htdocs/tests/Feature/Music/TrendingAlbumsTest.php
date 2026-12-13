<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserRole;
use App\Livewire\Actions\ToggleAlbumTrending;
use App\Livewire\Admin\TrendingAlbums as AdminTrendingAlbums;
use App\Livewire\Albums\Index as AlbumsIndex;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "Hear what's trending" row at the top of the front page, the
 * albums that carry the flag, and the pages around them.
 *
 * An album is a `playlists` row with the `is_album` flag; the
 * trending flag (`is_trending` + `trending_position`) is curated by
 * an administrator on `/admin/trending`, exactly like the promoted
 * tracks of the front page.
 */
class TrendingAlbumsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The roles and the permissions.
        $this->seed(LaratrustSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();

        $user->addRole(UserRole::Admin->value);

        return $user->refresh();
    }

    private function listener(): User
    {
        $user = User::factory()->create();

        $user->addRole(UserRole::Listener->value);

        return $user->refresh();
    }

    /**
     * A public album of the account's default persona.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function album(User $user, array $attributes = []): Playlist
    {
        return Playlist::factory()
            ->for(PersonaTest::personaOf($user))
            ->album()
            ->create($attributes);
    }

    // -----------------------------------------------------------------
    // The front page
    // -----------------------------------------------------------------

    public function test_the_front_page_opens_with_the_trending_albums(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);
        $this->album($artist, ['title' => 'Ordinary One']);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('data-test="trending-albums"', $html);
        $this->assertStringContainsString('Trending One', $html);
        $this->assertStringNotContainsString('Ordinary One', $html);
    }

    public function test_the_trending_row_is_a_carousel_with_arrows(): void
    {
        // The front page row is the app's OWN `<flux:carousel>`
        // (the Flux Pro package is not installed): one row, the
        // tiles as its slides, arrows on the sides.
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);
        $this->album($artist, ['title' => 'Trending Two', 'is_trending' => true, 'trending_position' => 2]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        // The scroller and its Alpine scope are on the page, and
        // the caller's class merged with the component's own.
        $this->assertStringContainsString('x-data="fluxCarousel"', $html);
        $this->assertStringContainsString('data-flux-carousel-viewport', $html);
        $this->assertStringContainsString('class="relative pb-1"', $html);

        // Both arrows render SERVER-DISABLED (nothing is clickable
        // before Alpine boots) and carry their state bindings.
        $this->assertSame(2, substr_count($html, 'data-flux-carousel-prev') + substr_count($html, 'data-flux-carousel-next'));
        $this->assertStringContainsString(':disabled="! canPrev"', $html);
        $this->assertStringContainsString(':disabled="! canNext"', $html);

        // Every album sits in its own slide (`<li>` of the
        // viewport), and the tile keeps its markers inside it.
        $this->assertSame(
            2,
            substr_count($html, 'data-flux-carousel-item'),
            'Every trending album is a slide of the carousel.',
        );
        $this->assertSame(
            2,
            substr_count($html, 'data-test="trending-album-tile"'),
            'The tile renders inside the slide.',
        );
    }

    public function test_the_row_is_not_rendered_when_no_album_is_trending(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Ordinary One']);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-test="trending-albums"', $html);
    }

    public function test_a_signed_in_user_sees_the_row_too(): void
    {
        $artist = User::factory()->create();
        $viewer = User::factory()->create();

        $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);

        $this->actingAs($viewer)
            ->get('/')
            ->assertOk()
            ->assertSee('Trending One');
    }

    public function test_the_row_follows_the_administrator_order(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Second One', 'is_trending' => true, 'trending_position' => 2]);
        $this->album($artist, ['title' => 'First One', 'is_trending' => true, 'trending_position' => 1]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertLessThan(
            strpos($html, 'Second One'),
            strpos($html, 'First One'),
            'The trending row must follow the curated order.',
        );
    }

    public function test_a_private_album_is_never_in_the_row(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, [
            'title' => 'Secret One',
            'is_public' => false,
            'is_trending' => true,
            'trending_position' => 1,
        ]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('Secret One', $html);
    }

    public function test_a_trending_playlist_is_not_in_the_row(): void
    {
        $artist = User::factory()->create();

        // A playlist (not an album) that somehow carries the flag.
        Playlist::factory()
            ->for(PersonaTest::personaOf($artist))
            ->create(['title' => 'A Curation', 'is_trending' => true, 'trending_position' => 1]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('A Curation', $html);
    }

    public function test_a_blocked_personas_album_is_not_in_the_row(): void
    {
        $artist = User::factory()->create();

        PersonaTest::personaOf($artist)->forceFill(['blocked_at' => now()])->save();

        $this->album($artist, ['title' => 'Hidden One', 'is_trending' => true, 'trending_position' => 1]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('Hidden One', $html);
    }

    public function test_the_row_shows_at_most_twenty_albums(): void
    {
        $artist = User::factory()->create();

        foreach (range(1, 22) as $position) {
            $this->album($artist, [
                'title' => 'Album '.$position,
                'is_trending' => true,
                'trending_position' => $position,
            ]);
        }

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertSame(
            20,
            substr_count($html, 'data-test="trending-album-tile"'),
            'The front page shows the first twenty trending albums.',
        );
        $this->assertStringContainsString('Album 20', $html);
        $this->assertStringNotContainsString('Album 21', $html);

        // The rest stays reachable on the explore page.
        $explore = (string) $this->get('/albums')->assertOk()->getContent();

        $this->assertStringContainsString('Album 21', $explore);
        $this->assertStringContainsString('Album 22', $explore);
    }

    public function test_the_tile_plays_only_the_public_tracks_of_the_album(): void
    {
        $artist = User::factory()->create();
        $persona = PersonaTest::personaOf($artist);

        $album = $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);

        $public = Track::factory()->for($persona)->create(['title' => 'Open Track']);
        $private = Track::factory()->for($persona)->private()->create(['title' => 'Secret Track']);

        $album->tracks()->attach($public->id, ['position' => 1]);
        $album->tracks()->attach($private->id, ['position' => 2]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        // The payload travels as a JSON STRING (the CSP-safe build
        // of Alpine has no `JSON` global) and it carries the PUBLIC
        // track only -- a private track never reaches the browser.
        preg_match_all("/idsJson: '([^']*)'/", $html, $matches);

        $this->assertSame([[$public->id]], array_map(
            static fn (string $json): array => json_decode($json, true),
            $matches[1],
        ));
        $this->assertStringNotContainsString((string) $private->id, implode(' ', $matches[1]));
    }

    public function test_an_album_without_a_public_track_has_no_play_button(): void
    {
        $artist = User::factory()->create();
        $persona = PersonaTest::personaOf($artist);

        $album = $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);

        $album->tracks()->attach(
            Track::factory()->for($persona)->private()->create()->id,
            ['position' => 1],
        );

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Trending One', $html);
        $this->assertStringNotContainsString('data-test="trending-album-play"', $html);
    }

    // -----------------------------------------------------------------
    // The admin page
    // -----------------------------------------------------------------

    public function test_a_guest_cannot_open_the_admin_page(): void
    {
        $this->get(route('admin.trending'))->assertRedirect(route('login'));
    }

    public function test_a_regular_user_cannot_open_the_admin_page(): void
    {
        $this->actingAs($this->listener())
            ->get(route('admin.trending'))
            ->assertForbidden();
    }

    public function test_an_admin_can_put_an_album_in_the_row_and_take_it_off(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $album = $this->album($artist, ['title' => 'Night Drive']);

        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('promote', $album->id);

        $this->assertTrue($album->refresh()->is_trending);
        $this->assertSame(1, $album->trending_position);

        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('unpromote', $album->id);

        $this->assertFalse($album->refresh()->is_trending);
        $this->assertNull($album->trending_position);
    }

    public function test_an_album_joins_the_end_of_the_row(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $first = $this->album($artist, ['title' => 'First One', 'is_trending' => true, 'trending_position' => 1]);
        $second = $this->album($artist, ['title' => 'Second One']);

        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('promote', $second->id);

        $this->assertSame(1, $first->refresh()->trending_position);
        $this->assertSame(2, $second->refresh()->trending_position);
    }

    public function test_an_admin_can_reorder_the_row(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $first = $this->album($artist, ['title' => 'First One', 'is_trending' => true, 'trending_position' => 1]);
        $second = $this->album($artist, ['title' => 'Second One', 'is_trending' => true, 'trending_position' => 2]);

        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('reorder', [$second->id, $first->id]);

        $this->assertSame(1, $second->refresh()->trending_position);
        $this->assertSame(2, $first->refresh()->trending_position);
    }

    public function test_the_chevrons_move_an_album_and_persist_it(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $first = $this->album($artist, ['title' => 'First One', 'is_trending' => true, 'trending_position' => 1]);
        $second = $this->album($artist, ['title' => 'Second One', 'is_trending' => true, 'trending_position' => 2]);

        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('moveUp', $second->id);

        $this->assertSame(1, $second->refresh()->trending_position);
        $this->assertSame(2, $first->refresh()->trending_position);
    }

    public function test_a_reordering_never_drops_an_album_from_the_row(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $first = $this->album($artist, ['title' => 'First One', 'is_trending' => true, 'trending_position' => 1]);
        $second = $this->album($artist, ['title' => 'Second One', 'is_trending' => true, 'trending_position' => 2]);

        // A partial (and hostile) list: the second album is not
        // mentioned at all.
        Livewire::actingAs($admin)
            ->test(AdminTrendingAlbums::class)
            ->call('reorder', [$second->id]);

        $this->assertTrue($first->refresh()->is_trending);
        $this->assertTrue($second->refresh()->is_trending);
    }

    public function test_a_user_without_the_permission_cannot_flag_an_album(): void
    {
        $listener = $this->listener();
        $artist = User::factory()->create();

        $album = $this->album($artist, ['title' => 'Night Drive']);

        $this->expectException(AuthorizationException::class);

        (new ToggleAlbumTrending)->toggle($listener, $album);
    }

    public function test_a_private_album_cannot_be_flagged(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $album = $this->album($artist, ['title' => 'Secret One', 'is_public' => false]);

        $this->expectException(AuthorizationException::class);

        (new ToggleAlbumTrending)->toggle($admin, $album);
    }

    public function test_a_playlist_cannot_be_flagged(): void
    {
        $admin = $this->admin();
        $artist = User::factory()->create();

        $playlist = Playlist::factory()
            ->for(PersonaTest::personaOf($artist))
            ->create(['title' => 'A Curation']);

        $this->expectException(AuthorizationException::class);

        (new ToggleAlbumTrending)->toggle($admin, $playlist);
    }

    // -----------------------------------------------------------------
    // The explore page
    // -----------------------------------------------------------------

    public function test_the_explore_page_lists_the_whole_trending_row(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);
        $this->album($artist, ['title' => 'Ordinary One']);

        $html = (string) $this->get('/albums')->assertOk()->getContent();

        $this->assertStringContainsString('Trending One', $html);
        $this->assertStringNotContainsString('Ordinary One', $html);
    }

    public function test_the_all_albums_tab_lists_every_public_album(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Trending One', 'is_trending' => true, 'trending_position' => 1]);
        $this->album($artist, ['title' => 'Ordinary One']);
        $this->album($artist, ['title' => 'Secret One', 'is_public' => false]);

        $html = (string) $this->get('/albums?tab=all')->assertOk()->getContent();

        $this->assertStringContainsString('Trending One', $html);
        $this->assertStringContainsString('Ordinary One', $html);
        $this->assertStringNotContainsString('Secret One', $html);
    }

    public function test_the_explore_page_switches_tabs_without_leaving_the_page(): void
    {
        $artist = User::factory()->create();

        $this->album($artist, ['title' => 'Ordinary One']);

        Livewire::test(AlbumsIndex::class)
            ->assertDontSee('Ordinary One')
            ->call('setTab', 'all')
            ->assertSet('tab', 'all')
            ->assertSee('Ordinary One');
    }

    public function test_the_explore_page_ignores_an_unknown_tab(): void
    {
        Livewire::test(AlbumsIndex::class)
            ->call('setTab', 'nonsense')
            ->assertSet('tab', 'trending');
    }

    public function test_the_explore_page_is_in_the_sitemap(): void
    {
        $xml = (string) $this->get('/sitemap-static-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.route('albums.index').'</loc>', $xml);
    }
}
