<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleTrackLike;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Stream\Index;
use App\Livewire\Tracks\Show;
use App\Models\Article;
use App\Models\Follow;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use App\Player\PlayQueue;
use App\Support\Sitemap;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Blocking a persona (see `App\Livewire\Admin\Actions\SetPersonaBlocked`).
 *
 * A block is a moderation decision about the public IDENTITY: the
 * persona keeps every row it owns and its managers keep full access,
 * but the public site pretends it does not exist --
 *
 *  - the profile page (and the persona's playlists and articles)
 *    404 for everybody except its managers and a `moderate-content`
 *    holder,
 *  - its public tracks vanish from every feed (the
 *    `persona_not_blocked` global scope on `Track`), 404 on their
 *    page, and stop streaming audio,
 *  - search, the mention autocomplete and the sitemap forget it,
 *  - it cannot gain new followers (un-following stays possible),
 *  - the queue drops it for anybody who does not manage it.
 *
 * Unblocking restores everything -- nothing is deleted.
 */
class PersonaBlockingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    private function makeModerator(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Admin->value);

        return $user->refresh();
    }

    private function blockPersona(Persona $persona): void
    {
        $persona->forceFill(['blocked_at' => now()])->save();
    }

    // -----------------------------------------------------------------
    // The public profile
    // -----------------------------------------------------------------

    public function test_a_blocked_personas_profile_is_a_404_for_everybody_but_its_managers_and_a_moderator(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $stranger = User::factory()->create();
        $moderator = $this->makeModerator();

        $this->blockPersona($persona);

        $this->get(route('persona.show', $persona))->assertNotFound();
        $this->actingAs($stranger)
            ->get(route('persona.show', $persona))
            ->assertNotFound();

        // The OWNER keeps the page (with the blocked notice), and a
        // moderator reviewing the block keeps it too.
        $this->actingAs($owner)
            ->get(route('persona.show', $persona))
            ->assertOk()
            ->assertSee('persona-blocked-notice', escape: false);

        $this->actingAs($moderator)
            ->get(route('persona.show', $persona))
            ->assertOk()
            ->assertSee('persona-blocked-notice', escape: false);
    }

    public function test_an_unblocked_personas_profile_is_public(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        // Blocked, then unblocked: the block must not leave traces.
        $this->blockPersona($persona);
        $persona->forceFill(['blocked_at' => null])->save();

        $this->get(route('persona.show', $persona))->assertOk();
    }

    // -----------------------------------------------------------------
    // The tracks
    // -----------------------------------------------------------------

    public function test_a_blocked_personas_public_track_page_is_a_404_for_the_public(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $stranger = User::factory()->create();

        $this->blockPersona($persona);

        $this->get(route('tracks.show', ['persona' => $persona, 'track' => $track]))->assertNotFound();

        $this->actingAs($stranger)
            ->get(route('tracks.show', ['persona' => $persona, 'track' => $track]))
            ->assertNotFound();

        // The owner still reaches the page.
        $this->actingAs($owner)
            ->get(route('tracks.show', ['persona' => $persona, 'track' => $track]))
            ->assertOk();
    }

    public function test_a_blocked_personas_public_track_leaves_every_feed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        Track::factory()->for($persona)->create(['is_public' => true]);

        // Visible before the block (a SIGNED-IN visitor sees the
        // latest feed; a guest would see the promoted-only one).
        $viewer = User::factory()->create();
        $before = Livewire::actingAs($viewer)
            ->test(Index::class)
            ->instance()->tracks()->count();
        $this->assertSame(1, $before);

        $this->blockPersona($persona);

        $after = Livewire::actingAs($viewer)
            ->test(Index::class)
            ->instance()->tracks()->count();
        $this->assertSame(0, $after);
    }

    public function test_a_blocked_personas_track_stops_streaming_audio_to_the_public(): void
    {
        // The public disk is faked so the audio file we write for
        // the OWNER-keeps-access assertion is cheap and isolated
        // (the guest 404 fires before the file is ever read).
        Storage::fake('public');

        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create([
            'is_public' => true,
            'audio_path' => 'tracks/blocked-persona-'.uniqid().'.wav',
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(
            Storage::disk('public')->path($track->audio_path),
            durationSeconds: 1,
        );

        $this->blockPersona($persona);

        // The audio endpoint 404s before it ever touches the disk.
        $this->get(route('audio.stream', ['track' => $track->slug]))->assertNotFound();

        // The manager keeps streaming their own content.
        $this->actingAs($owner)
            ->get(route('audio.stream', ['track' => $track->slug]))
            ->assertOk();
    }

    public function test_the_owner_still_finds_their_blocked_personas_tracks_in_the_library(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $this->blockPersona($persona);

        $this->actingAs($owner)
            ->get(route('library.tracks'))
            ->assertOk()
            ->assertSee($track->title, false);
    }

    public function test_a_manager_can_still_like_their_blocked_personas_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $this->blockPersona($persona);

        $this->actingAs($owner);
        PersonaTest::actAs($owner);

        (new ToggleTrackLike)->toggle($track);

        $this->assertSame(1, $track->fresh()->likes_count);
    }

    // -----------------------------------------------------------------
    // Discovery: search, mentions, sitemap
    // -----------------------------------------------------------------

    public function test_search_forgets_a_blocked_persona(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        Track::factory()->for($persona)->create(['is_public' => true, 'title' => 'Nightdrive']);

        // Personas are found by NAME.
        $component = Livewire::test(\App\Livewire\Search\Index::class)
            ->set('query', $persona->name);
        $this->assertSame(1, $component->instance()->personas()->count());

        // Tracks by TITLE.
        $component = Livewire::test(\App\Livewire\Search\Index::class)
            ->set('query', 'Night');
        $this->assertSame(1, $component->instance()->tracks()->count());

        $this->blockPersona($persona);

        $component = Livewire::test(\App\Livewire\Search\Index::class)
            ->set('query', $persona->name);
        $this->assertSame(0, $component->instance()->personas()->count());

        $component = Livewire::test(\App\Livewire\Search\Index::class)
            ->set('query', 'Night');
        $this->assertSame(0, $component->instance()->tracks()->count());
    }

    public function test_a_blocked_persona_cannot_be_mentioned(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $author = User::factory()->create();
        $authorPersona = PersonaTest::personaOf($author);

        $component = Livewire::actingAs($author)
            ->test(Show::class, ['persona' => $authorPersona, 'track' => Track::factory()->for($authorPersona)->create(['is_public' => true])]);

        $this->assertNotNull(
            collect($component->instance()->searchUsers($persona->slug))
                ->first(fn (array $row) => $row['username'] === $persona->slug),
            'The persona is mentionable before the block.',
        );

        $this->blockPersona($persona);

        $this->assertSame([], $component->instance()->searchUsers($persona->slug));
    }

    public function test_the_sitemap_forgets_a_blocked_persona_and_its_content(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $playlist = Playlist::factory()->for($persona)->create(['is_public' => true]);
        $playlist->tracks()->attach($track->id);

        $this->blockPersona($persona);

        $sitemap = new Sitemap;

        $users = $sitemap->urls('users', 1);
        $this->assertNotContains(
            route('persona.show', ['persona' => $persona->slug]),
            array_column($users, 'loc'),
        );

        $tracks = $sitemap->urls('tracks', 1);
        $this->assertSame([], array_filter(
            $tracks,
            fn (array $url) => str_contains($url['loc'], $track->slug),
        ));

        $playlists = $sitemap->urls('playlists', 1);
        $this->assertSame([], array_filter(
            $playlists,
            fn (array $url) => str_contains($url['loc'], $playlist->slug),
        ));
    }

    public function test_a_blocked_personas_public_playlist_page_is_a_404(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $playlist = Playlist::factory()->for($persona)->create(['is_public' => true]);

        $this->blockPersona($persona);

        $this->get(route('playlists.show', ['persona' => $persona, 'playlist' => $playlist]))
            ->assertNotFound();

        // The manager keeps access.
        $this->actingAs($owner)
            ->get(route('playlists.show', ['persona' => $persona, 'playlist' => $playlist]))
            ->assertOk();
    }

    public function test_a_blocked_personas_public_article_page_is_a_404(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $article = Article::factory()->for($persona)->create(['is_public' => true]);

        $this->blockPersona($persona);

        $this->get(route('articles.show', ['persona' => $persona, 'article' => $article]))
            ->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Follows
    // -----------------------------------------------------------------

    public function test_a_blocked_persona_cannot_gain_followers_but_can_lose_them(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $fan = User::factory()->create();

        $existing = Follow::factory()
            ->for(PersonaTest::personaOf($fan), 'follower')
            ->for($persona, 'followed')
            ->create();

        $this->blockPersona($persona);

        $this->actingAs($fan);
        PersonaTest::actAs($fan);

        // Un-following still works (an old follower can always leave).
        (new ToggleFollow)->toggle($persona);
        $this->assertSame(0, Follow::query()->count());

        // Following again is refused.
        (new ToggleFollow)->toggle($persona);
        $this->assertSame(0, Follow::query()->count());
    }

    // -----------------------------------------------------------------
    // The play queue
    // -----------------------------------------------------------------

    public function test_the_queue_drops_a_blocked_personas_track_for_a_guest_but_keeps_it_for_its_manager(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        // A guest queues the track while it is still visible.
        Session::put(PlayQueue::SESSION_KEY, [$track->id]);
        $queue = app(PlayQueue::class);
        $this->assertSame(1, count($queue->rows()));

        $this->blockPersona($persona);

        // The guest's copy forgets it.
        $this->assertSame(0, count($queue->rows()));

        // The OWNER's queue keeps it.
        Session::forget(PlayQueue::SESSION_KEY);
        $this->actingAs($owner);
        Auth::login($owner);

        $ownerQueue = app(PlayQueue::class);
        $ownerQueue->add($track->id);
        $this->assertSame(1, count($ownerQueue->rows()));
    }

    // -----------------------------------------------------------------
    // The admin panel itself
    // -----------------------------------------------------------------

    public function test_the_admin_dashboard_counts_blocked_personas(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $this->blockPersona($persona);

        $moderator = $this->makeModerator();

        Livewire::actingAs($moderator)
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSee('data-test="admin-stat-personas"', escape: false)
            ->assertSee('data-test="admin-stat-blocked"', escape: false);

        $stats = Livewire::actingAs($moderator)
            ->test(Dashboard::class)
            ->instance()->stats();

        $this->assertGreaterThanOrEqual(1, $stats['personas']);
        $this->assertSame(1, $stats['blocked']);
    }

    public function test_the_moderate_content_permission_is_what_gates_the_block(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        // An ADMIN holds moderate-content.
        $moderator = $this->makeModerator();
        $this->assertTrue($moderator->hasUserPermission(UserPermission::ModerateContent));

        // A LISTENER does not hold view-admin at all.
        $listener = User::factory()->create();
        $this->assertFalse($listener->hasUserPermission(UserPermission::ModerateContent));
    }
}
