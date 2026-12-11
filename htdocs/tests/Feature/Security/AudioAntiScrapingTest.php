<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The anti-scraping layers of the audio endpoints.
 *
 * The audio URL used to be `/audio/{slug}` -- and a slug is derived
 * from the title, so the whole catalogue could be walked by guessing
 * names. It is now
 *
 *   /audio/{stream key}?expires=...&signature=...
 *
 * (see `App\Support\AudioUrl`), on top of per-IP budgets, a download
 * budget and the bot guard. None of this makes a public track
 * undownloadable -- a browser can play it, so a bot can ask for the
 * same bytes -- it makes doing it in bulk slow and visible.
 *
 * The nginx half of the story (the `limit_rate` shaping and the
 * `limit_req` zone) lives in `docker/resources/nginx/laravel.conf`
 * and cannot be asserted from PHPUnit.
 */
class AudioAntiScrapingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('tracks');
    }

    private function makeTrack(bool $isPublic = true): Track
    {
        $user = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/scrape-'.$user->id.'.wav',
            'mime_type' => 'audio/wav',
            'is_public' => $isPublic,
        ]);

        Storage::disk('tracks')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(Storage::disk('tracks')->path($track->audio_path), durationSeconds: 1);

        return $track;
    }

    // -----------------------------------------------------------------
    // The stream key and the signature
    // -----------------------------------------------------------------

    public function test_every_track_gets_a_unique_opaque_stream_key(): void
    {
        $first = $this->makeTrack();
        $second = $this->makeTrack();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $first->stream_key);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $second->stream_key);
        $this->assertNotSame($first->stream_key, $second->stream_key);
    }

    public function test_a_slug_is_not_a_valid_stream_address(): void
    {
        // The old URL is dead: the route binds on `stream_key`, so a
        // guessed (or sitemap-derived) slug no longer reaches the audio.
        $track = $this->makeTrack();

        $this->get('/audio/'.$track->slug)->assertNotFound();
    }

    public function test_a_request_without_a_signature_is_refused(): void
    {
        $track = $this->makeTrack();

        $this->get('/audio/'.$track->stream_key)->assertForbidden();
    }

    public function test_a_tampered_signature_is_refused(): void
    {
        $track = $this->makeTrack();

        $url = AudioUrl::stream($track).'&signature=tampered';

        $this->get($url)->assertForbidden();
    }

    public function test_an_expired_signature_is_refused(): void
    {
        config(['media.stream.url_ttl_minutes' => 5]);

        $track = $this->makeTrack();
        $url = AudioUrl::stream($track);

        $this->travel(6)->minutes(function () use ($url): void {
            $this->get($url)->assertForbidden();
        });

        // Inside the window the same URL still works.
        $this->get(AudioUrl::stream($track))->assertOk();
    }

    public function test_the_signed_url_carries_the_stream_key_and_not_the_slug(): void
    {
        $track = $this->makeTrack();

        $url = AudioUrl::stream($track);

        $this->assertStringStartsWith('/audio/'.$track->stream_key.'?', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringNotContainsString($track->slug, $url);
    }

    public function test_the_download_flag_can_ride_on_a_signed_url(): void
    {
        // `?download=1` is appended by the click-minting action
        // (`GlobalPlayer::mintDownload()`) AFTER the url was signed;
        // the route's `signed:relative,download` middleware
        // ignores it, and the controller gates the flag itself.
        $track = $this->makeTrack();

        $this->get(AudioUrl::download($track))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$track->slug.'.wav"');
    }

    public function test_a_missing_stream_key_is_generated_on_first_mint(): void
    {
        // A row that predates the column (or was inserted without the
        // model) gets its key the first time a URL is minted for it.
        $track = $this->makeTrack();
        DB::table('tracks')->where('id', $track->id)->update(['stream_key' => null]);
        $track->refresh();
        $this->assertNull($track->stream_key);

        $url = AudioUrl::stream($track);

        $track->refresh();
        $this->assertNotNull($track->stream_key);
        $this->assertStringContainsString('/audio/'.$track->stream_key.'?', $url);

        // And the freshly minted URL actually plays.
        $this->get($url)->assertOk();
    }

    public function test_the_peaks_stay_on_the_slug_without_a_signature(): void
    {
        // The peaks are a few KB of derived data and every waveform on
        // a page is one request, so they deliberately keep the slug
        // and no signature. The visibility rule still applies.
        $track = $this->makeTrack();
        $track->forceFill(['waveform_path' => 'audio/'.$track->id.'/peaks.json'])->save();
        Storage::disk('tracks')->put(
            (string) $track->waveform_path,
            json_encode(['duration_ms' => 1000, 'peaks' => [0.1, 0.2]], JSON_THROW_ON_ERROR),
        );

        $this->get('/audio/'.$track->slug.'/peaks')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json');
    }

    // -----------------------------------------------------------------
    // The budgets
    // -----------------------------------------------------------------

    public function test_the_stream_budget_refuses_a_flood(): void
    {
        config(['media.stream.stream_per_minute' => 3]);

        $track = $this->makeTrack();

        for ($i = 0; $i < 3; $i++) {
            $this->get(AudioUrl::stream($track))->assertOk();
        }

        $this->get(AudioUrl::stream($track))->assertStatus(429);
    }

    public function test_the_peaks_budget_is_separate_from_the_stream_budget(): void
    {
        config([
            'media.stream.stream_per_minute' => 1,
            'media.stream.peaks_per_minute' => 10,
        ]);

        $track = $this->makeTrack();
        $track->forceFill(['waveform_path' => 'audio/'.$track->id.'/peaks.json'])->save();
        Storage::disk('tracks')->put(
            (string) $track->waveform_path,
            json_encode(['duration_ms' => 1000, 'peaks' => [0.1, 0.2]], JSON_THROW_ON_ERROR),
        );

        // The stream budget is spent...
        $this->get(AudioUrl::stream($track))->assertOk();
        $this->get(AudioUrl::stream($track))->assertStatus(429);

        // ...but the peaks bucket is untouched.
        $this->get('/audio/'.$track->slug.'/peaks')->assertOk();
    }

    public function test_the_download_budget_refuses_bulk_downloads(): void
    {
        config(['media.stream.downloads_per_hour' => 3]);

        $track = $this->makeTrack();

        for ($i = 0; $i < 3; $i++) {
            $this->get(AudioUrl::download($track))->assertOk();
        }

        // The 4th download of the hour is refused -- even though the
        // stream itself is still available.
        $this->get(AudioUrl::download($track))->assertStatus(429);
        $this->get(AudioUrl::stream($track))->assertOk();
    }

    public function test_a_download_refusal_does_not_poison_the_stream_budget(): void
    {
        // The download budget is its own bucket: once it is spent, the
        // listener can still STREAM (the throttle's stream budget is a
        // separate limiter).
        config(['media.stream.downloads_per_hour' => 1, 'media.stream.stream_per_minute' => 30]);

        $track = $this->makeTrack();

        $this->get(AudioUrl::download($track))->assertOk();
        $this->get(AudioUrl::download($track))->assertStatus(429);
        $this->get(AudioUrl::stream($track))->assertOk();
    }

    // -----------------------------------------------------------------
    // The bot guard
    // -----------------------------------------------------------------

    public function test_the_bot_guard_is_log_only_by_default(): void
    {
        // `curl` and most scrapers send neither `Sec-Fetch-Dest` nor
        // `Referer`. Logging about them is the default; refusing them
        // is opt-in, because a privacy browser that strips both
        // headers would otherwise lose playback.
        $track = $this->makeTrack();

        $this->get(AudioUrl::stream($track))->assertOk();
    }

    public function test_the_bot_guard_can_be_told_to_refuse(): void
    {
        config(['media.stream.bot_guard.enforce' => true]);

        $track = $this->makeTrack();

        // Neither header: the shape of a scripted fetch.
        $this->get(AudioUrl::stream($track))->assertForbidden();

        // A browser always sends one of them.
        $this->withHeader('Sec-Fetch-Dest', 'audio')->get(AudioUrl::stream($track))->assertOk();
        $this->withHeader('Referer', config('app.url'))->get(AudioUrl::stream($track))->assertOk();
    }

    // -----------------------------------------------------------------
    // robots.txt
    // -----------------------------------------------------------------

    public function test_robots_txt_disallows_the_audio_and_embed_routes(): void
    {
        $content = (string) $this->get('/robots.txt')->getContent();

        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /audio/', $content);
        $this->assertStringContainsString('Disallow: /embed/', $content);
    }

    public function test_robots_txt_blocks_the_elevenlabs_agents(): void
    {
        $content = (string) $this->get('/robots.txt')->getContent();

        $this->assertStringContainsString("User-agent: ElevenlabsCrawler\nDisallow: /", $content);
        $this->assertStringContainsString("User-agent: ElevenlabsBot\nDisallow: /", $content);
    }
}
