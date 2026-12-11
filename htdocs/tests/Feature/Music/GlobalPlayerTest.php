<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class GlobalPlayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Fake the public disk so any URL/path generation that
        // touches the disk doesn't read the user's real
        // storage/app/public/. The test only calls
        // `Storage::disk('public')->url(...)` for URL assertion,
        // but consistency with the rest of the suite keeps the
        // regression guard happy. See
        // UploadAuditTest::test_no_test_uses_real_public_disk.
        Storage::fake('public');
    }

    public function test_audio_url_is_a_signed_path_relative_url(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $component = new GlobalPlayer;
        $url = (string) $component->audioUrl($track->id);

        // Path-relative: no scheme, no host. The browser resolves it
        // against the page's origin, which is what we want.
        $this->assertStringStartsWith('/audio/'.$track->stream_key, $url);
        $this->assertStringNotContainsString('://', $url);

        // The mint keeps its signature (an inert decoration since the
        // stream route dropped the signed middleware -- the mint is
        // now only the fallback for payloads without a stream key).
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringNotContainsString($track->slug, $url);
    }

    public function test_track_summary_carries_the_stream_key_for_client_side_urls(): void
    {
        // The player builds `/audio/<stream key>` from the payload --
        // that is what makes play start without a mint round trip.
        // The summary is what a restored session reads.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $component = new GlobalPlayer;
        $summary = $component->trackSummary($track->id);

        $this->assertSame($track->stream_key, $summary['stream_key']);
        $this->assertTrue($summary['is_public']);
    }

    public function test_audio_url_returns_null_for_missing_track(): void
    {
        $component = new GlobalPlayer;

        $this->assertNull($component->audioUrl(99_999));
    }

    public function test_peaks_url_resolves_to_a_path_relative_url(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'waveform_path' => 'tracks/'.$user->id.'/peaks.json',
        ]);

        $component = new GlobalPlayer;
        $url = $component->peaksUrl($track->id);

        // The peaks live on the private disk and are streamed
        // through the controller, so the URL is a route, not a
        // static file on the public disk.
        $this->assertSame(parse_url(route('audio.peaks', ['track' => $track->slug]), PHP_URL_PATH), $url);
        $this->assertStringStartsWith('/audio/', (string) $url);
        $this->assertStringNotContainsString('://', (string) $url);
    }

    public function test_peaks_url_returns_null_when_no_waveform(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'waveform_path' => null,
        ]);

        $component = new GlobalPlayer;

        $this->assertNull($component->peaksUrl($track->id));
    }

    public function test_track_summary_returns_shape_alpine_can_consume(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'duration_ms' => 1234,
        ]);

        $component = new GlobalPlayer;
        $summary = $component->trackSummary($track->id);

        $this->assertSame($track->id, $summary['id']);
        $this->assertSame($track->slug, $summary['slug']);
        $this->assertSame($track->title, $summary['title']);
        $this->assertSame($user->name, $summary['artist']);
        $this->assertSame(1234, $summary['duration_ms']);
    }

    public function test_track_summary_returns_null_for_missing_track(): void
    {
        $component = new GlobalPlayer;

        $this->assertNull($component->trackSummary(99_999));
    }
}
