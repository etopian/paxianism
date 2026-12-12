<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The waveform peaks are answered from the APPLICATION CACHE.
 *
 * A page can hold twenty waveforms and every one of them is a request
 * to `audio.peaks`; the JSON is a few KB of immutable derived data, so
 * the first request reads the file once and every later one is served
 * from memory -- no disk read and no nginx handoff.
 *
 * The visibility rule is unchanged and is checked on EVERY request
 * (the cache holds the bytes, never the permission).
 */
class PeaksCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('tracks');
        Storage::fake('public');
    }

    private ?User $owner = null;

    private function makeTrack(bool $isPublic = true, string $waveformPath = 'audio/7/peaks.json'): Track
    {
        $user = User::factory()->create();
        $this->owner = $user;

        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/peaks-test.wav',
            'mime_type' => 'audio/wav',
            'waveform_path' => $waveformPath,
            'is_public' => $isPublic,
        ]);

        Storage::disk('tracks')->makeDirectory(dirname($waveformPath));
        Storage::disk('tracks')->put($waveformPath, json_encode(['peaks' => [0.1, 0.2]]));

        return $track;
    }

    public function test_the_second_request_is_served_from_the_cache_without_touching_the_disk(): void
    {
        $track = $this->makeTrack();

        $url = route('audio.peaks', ['track' => $track->slug]);

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json');

        // The file is GONE -- and the endpoint still answers, which it
        // only can from the cache.
        Storage::disk('tracks')->delete('audio/7/peaks.json');

        $response = $this->get($url);

        $response->assertOk();
        $this->assertSame(['peaks' => [0.1, 0.2]], json_decode((string) $response->getContent(), true));
    }

    public function test_a_missing_file_is_still_a_404_on_the_first_request(): void
    {
        $track = $this->makeTrack();

        Storage::disk('tracks')->delete('audio/7/peaks.json');

        $this->get(route('audio.peaks', ['track' => $track->slug]))->assertNotFound();
    }

    public function test_a_reprocessed_track_never_serves_the_old_peaks(): void
    {
        $track = $this->makeTrack();

        $url = route('audio.peaks', ['track' => $track->slug]);

        $this->get($url)->assertOk();

        // The audio was replaced and the job rebuilt the peaks: the
        // file changes and the job drops the cached entry.
        Storage::disk('tracks')->put('audio/7/peaks.json', json_encode(['peaks' => [0.9]]));
        $track->forgetPeaksCache();

        $response = $this->get($url);

        $response->assertOk();
        $this->assertSame(['peaks' => [0.9]], json_decode((string) $response->getContent(), true));
    }

    public function test_the_processing_job_invalidates_the_cached_peaks(): void
    {
        // The job is the ONLY writer of the peaks file, so the
        // invalidation has to live there -- a rebuild that left the
        // cache alone would serve the old waveform forever.
        $source = file_get_contents(app_path('Jobs/ProcessTrackAudio.php'));

        $this->assertIsString($source);
        $this->assertStringContainsString('forgetPeaksCache()', $source);
    }

    public function test_caching_can_be_switched_off(): void
    {
        config(['media.peaks.cache_seconds' => 0]);

        $track = $this->makeTrack();

        $url = route('audio.peaks', ['track' => $track->slug]);

        $this->get($url)->assertOk();

        // Nothing was cached, so the deleted file is a 404.
        Storage::disk('tracks')->delete('audio/7/peaks.json');

        $this->get($url)->assertNotFound();
    }

    public function test_the_visibility_rule_is_checked_on_every_request_even_when_cached(): void
    {
        $track = $this->makeTrack(isPublic: false);

        $url = route('audio.peaks', ['track' => $track->slug]);

        // The owner fills the cache...
        $this->actingAs($this->owner)->get($url)->assertOk();

        // ...and a stranger still gets a 404: the cache holds the
        // bytes, never the permission.
        auth()->logout();

        $this->get($url)->assertNotFound();
    }

    public function test_the_peaks_are_never_handed_to_nginx(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack();

        $response = $this->get(route('audio.peaks', ['track' => $track->slug]));

        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
    }
}
