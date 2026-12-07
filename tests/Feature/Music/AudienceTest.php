<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\RecordListen;
use App\Livewire\Tracks\Stats;
use App\Models\Listen;
use App\Models\Track;
use App\Models\User;
use App\Support\Audience;
use App\Support\AudienceMap;
use App\Support\GeoIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The audience of a track: WHO listened to it.
 *
 * The page is the artist's own, and the reports are AGGREGATES --
 * there is no list of listeners anywhere in the app.
 */
class AudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_sees_the_audience_of_a_track(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'a',
            'played_at' => now()->subDay(),
            'country_code' => 'EG',
            'source' => 'profile',
        ]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'b',
            'played_at' => now()->subDay(),
            'country_code' => 'EG',
            'source' => 'playlist',
        ]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'c',
            'played_at' => now()->subDays(40),
            'country_code' => 'DE',
            'source' => 'external',
        ]);

        $this->actingAs($user);

        Livewire::test(Stats::class, [
            'persona' => $persona,
            'track' => $track,
        ])
            ->assertOk()
            ->assertSee('Egypt')
            ->assertSee('stats-country')
            ->assertSee('stats-map');
    }

    public function test_the_page_opens_for_the_owner(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        $this->actingAs($user);

        $this->get(route('tracks.stats', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->assertSee('stats-plays')
            ->assertSee('stats-window');
    }

    public function test_a_stranger_cannot_see_the_audience_of_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        $stranger = User::factory()->create();

        $this->actingAs($stranger);

        $this->get(route('tracks.stats', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertNotFound();
    }

    public function test_a_guest_cannot_see_the_audience_of_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        $this->get(route('tracks.stats', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertRedirect(route('login'));
    }

    public function test_the_track_has_to_belong_to_the_persona_in_the_url(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $other = User::factory()->create();
        $otherPersona = PersonaTest::personaOf($other);
        $track = Track::factory()->create(['persona_id' => $otherPersona->id]);

        $this->actingAs($user);

        $this->get(route('tracks.stats', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertNotFound();
    }

    public function test_the_report_reads_the_window_the_owner_asked_for(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'a',
            'played_at' => now()->subDay(),
            'country_code' => 'EG',
        ]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'b',
            'played_at' => now()->subDays(40),
            'country_code' => 'DE',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(Stats::class, [
            'persona' => $persona,
            'track' => $track,
        ]);

        // The default window is 28 days: the play of yesterday is in
        // it, the one of forty days ago is not.
        $component->assertSet('days', 28);
        $this->assertSame(['EG'], array_column($component->instance()->countries(), 'code'));

        $component->set('days', 90);
        $this->assertSame(['EG', 'DE'], array_column($component->instance()->countries(), 'code'));
    }

    public function test_the_window_is_clamped_to_the_windows_on_offer(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->create(['persona_id' => $persona->id]);

        $this->actingAs($user);

        $component = Livewire::test(Stats::class, [
            'persona' => $persona,
            'track' => $track,
        ]);

        // A hand-crafted value: the page only reads the windows it
        // offers.
        $component->set('days', 9999);

        $this->assertSame(28, $component->instance()->window());
    }

    public function test_the_map_marks_the_countries_that_have_plays(): void
    {
        $countries = [
            ['code' => 'EG', 'name' => 'Egypt', 'plays' => 10],
            ['code' => 'DE', 'name' => 'Germany', 'plays' => 2],
        ];

        $map = app(AudienceMap::class)->svg($countries);

        $this->assertStringContainsString('data-country="EG"', $map);
        $this->assertStringContainsString('audience-map__country--level-3', $map);
        $this->assertStringContainsString('audience-map__country--level-1', $map);
        $this->assertStringContainsString('data-plays="10"', $map);
    }

    public function test_the_report_counts_the_plays_and_the_listeners(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        // Two plays of the same listener (two different days) and one
        // of another one.
        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => $user->id,
            'played_at' => now()->subDays(3),
        ]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => $user->id,
            'played_at' => now()->subDay(),
        ]);

        Listen::factory()->create([
            'track_id' => $track->id,
            'user_id' => null,
            'session_token' => 'guest-1',
            'played_at' => now()->subDay(),
        ]);

        $audience = app(Audience::class);

        $this->assertSame(3, $audience->windowTotals($track, 28)['plays']);
        $this->assertSame(2, $audience->windowTotals($track, 28)['listeners']);

        $series = $audience->dailyPlays($track, 7);

        $this->assertCount(7, $series);
        $this->assertSame(2, $series[now()->subDay()->toDateString()]);
    }

    public function test_a_listen_records_the_country_of_the_listener(): void
    {
        if (! app(GeoIp::class)->isAvailable()) {
            $this->markTestSkipped('The geocoding database is not available.');
        }

        $track = Track::factory()->create();

        $request = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '41.32.0.1',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($track, $request);

        $listen = Listen::query()->first();

        $this->assertNotNull($listen);
        $this->assertSame('EG', $listen->country_code);
        $this->assertSame('direct', $listen->source);
    }

    public function test_a_listen_records_the_page_it_was_played_on(): void
    {
        $track = Track::factory()->create();

        // A play from a page of the site: the page says where the
        // play came from.
        $request = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_REFERER' => 'http://localhost/p/ali-hassan',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($track, $request);

        $listen = Listen::query()->first();

        $this->assertNotNull($listen);
        $this->assertSame('profile', $listen->source);
        $this->assertNull($listen->referrer_host);

        // The page of another track.
        $trackTwo = Track::factory()->create();

        $fromTrack = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.11',
            'HTTP_REFERER' => 'http://localhost/p/ali-hassan/track/freem-1',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($trackTwo, $fromTrack);

        $this->assertSame('track', Listen::query()->where('track_id', $trackTwo->id)->first()?->source);

        // A play from another site: the host is kept, the source is a
        // small bucket.
        $trackThree = Track::factory()->create();

        $external = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_REFERER' => 'https://news.example.com/story',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($trackThree, $external);

        $listenTwo = Listen::query()->where('track_id', $trackThree->id)->first();

        $this->assertNotNull($listenTwo);
        $this->assertSame('external', $listenTwo->source);
        $this->assertSame('news.example.com', $listenTwo->referrer_host);
    }

    public function test_the_geocoder_resolves_a_country(): void
    {
        $geo = app(GeoIp::class);

        if (! $geo->isAvailable()) {
            $this->markTestSkipped('The geocoding database is not available.');
        }

        $country = $geo->country('41.32.0.1');

        $this->assertNotNull($country);
        $this->assertSame('EG', $country['code']);
        $this->assertSame('Egypt', $country['name']);

        // A private address is nobody's country.
        $this->assertNull($geo->country('127.0.0.1'));
    }
}
