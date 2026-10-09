<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\TestCase;

class AudioStreamTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(bool $isPublic = true, string $mime = 'audio/wav'): Track
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'audio_path' => 'tracks/stream-'.$user->id.'.wav',
            'mime_type' => $mime,
            'is_public' => $isPublic,
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(
            Storage::disk('public')->path($track->audio_path),
            durationSeconds: 1,
        );

        return $track;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Fake the public disk so the audio file we write and
        // the routing layer's stream controller both see the
        // same sandboxed disk. Without this, the test would
        // write to and read from the user's real
        // storage/app/public/ — and the tearDown would wipe
        // their audio library.
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        // Fake disk is auto-cleaned by the framework. Do not
        // call File::deleteDirectory(Storage::disk('public')->...)
        // here.
        parent::tearDown();
    }

    public function test_public_track_streams_with_200(): void
    {
        $track = $this->makeTrack();

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'audio/wav');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_range_request_returns_206_partial_content(): void
    {
        $track = $this->makeTrack();
        $size = filesize(Storage::disk('public')->path($track->audio_path));

        $response = $this->withHeader('Range', 'bytes=0-1023')
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertStatus(206);
        $response->assertHeader('Content-Range', "bytes 0-1023/{$size}");
        $response->assertHeader('Accept-Ranges', 'bytes');
        // 1024 bytes of content for the first KB
        $this->assertSame(1024, strlen($response->streamedContent()));
    }

    public function test_private_track_returns_404_to_non_owner(): void
    {
        $track = $this->makeTrack(isPublic: false);

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertNotFound();
    }

    public function test_private_track_returns_200_to_owner(): void
    {
        $track = $this->makeTrack(isPublic: false);

        $response = $this->actingAs($track->user)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
    }

    public function test_missing_audio_file_returns_404(): void
    {
        $track = Track::factory()->create([
            'audio_path' => 'tracks/never-written.wav',
            'mime_type' => 'audio/wav',
        ]);

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertNotFound();
    }

    public function test_unknown_slug_returns_404(): void
    {
        $response = $this->get(route('audio.stream', ['track' => 'does-not-exist']));

        $response->assertNotFound();
    }

    public function test_public_track_sends_long_max_age_cache_control(): void
    {
        // The audio bytes are content-addressable by track slug
        // (re-uploads get a new slug), so public tracks can
        // be cached by the browser and intermediate CDNs for
        // 24h without revalidation. With the ETag/Last-Modified
        // we also send, the browser still re-validates on
        // reload, but a 304 response avoids the full file
        // transfer.
        //
        // Note: Symfony's ResponseHeaderBag normalizes
        // Cache-Control by ksort()ing the directive map, so
        // the on-the-wire order is `immutable, max-age=86400,
        // public` rather than the order we set them in.
        // Browsers don't care about the order.
        $track = $this->makeTrack();

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
        $response->assertHeader('Cache-Control', 'immutable, max-age=86400, public');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_private_track_sends_no_store_cache_control(): void
    {
        // Private tracks are owner-only; the bytes must not be
        // cached by the browser or any intermediary. A
        // mid-stream cache hit would expose audio the user
        // can't otherwise access.
        //
        // (Symfony normalizes directive order via ksort(), so
        // the on-the-wire header is `no-store, private`. The
        // presence of both directives is what matters.)
        $track = $this->makeTrack(isPublic: false);

        $response = $this->actingAs($track->user)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_response_includes_etag_and_last_modified(): void
    {
        $track = $this->makeTrack();

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
        // ETag is a strong validator (quoted) built from the
        // file's mtime + size. Any change to the file bumps
        // at least one, which forces the client to re-fetch.
        $etag = $response->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->assertMatchesRegularExpression('/^"[0-9a-f]+-[0-9a-f]+"$/i', $etag);
        // Last-Modified is in HTTP-date format per RFC 7231.
        $this->assertNotNull($response->headers->get('Last-Modified'));
        $this->assertSame(
            strtotime($response->headers->get('Last-Modified')),
            filemtime(Storage::disk('public')->path($track->audio_path)),
        );
    }

    public function test_if_none_match_returns_304_not_modified(): void
    {
        // The big performance win: when the client has a
        // current copy and re-validates with If-None-Match,
        // we answer 304 with no body instead of re-sending
        // the full audio. On a 5 MB track this saves ~5 MB
        // of transfer on every page reload.
        $track = $this->makeTrack();

        $first = $this->get(route('audio.stream', ['track' => $track->slug]));
        $first->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotNull($etag);

        $second = $this->withHeader('If-None-Match', $etag)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $second->assertStatus(304);
        $this->assertSame('', $second->getContent());
    }

    public function test_if_modified_since_returns_304_not_modified(): void
    {
        // The second half of the conditional-request story:
        // older clients and intermediate caches often only
        // send If-Modified-Since (no ETag). We honour that
        // path too, keyed on the file's mtime.
        $track = $this->makeTrack();

        $first = $this->get(route('audio.stream', ['track' => $track->slug]));
        $first->assertOk();
        $lastModified = $first->headers->get('Last-Modified');
        $this->assertNotNull($lastModified);

        $second = $this->withHeader('If-Modified-Since', $lastModified)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $second->assertStatus(304);
    }

    public function test_stale_if_modified_since_returns_200_with_body(): void
    {
        // Sanity: if the client claims a Last-Modified that's
        // older than the file, we re-send the body. Otherwise
        // a stale client could miss an update.
        $track = $this->makeTrack();

        $stale = gmdate('D, d M Y H:i:s', time() - 86400).' GMT';

        $response = $this->withHeader('If-Modified-Since', $stale)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
    }
}
