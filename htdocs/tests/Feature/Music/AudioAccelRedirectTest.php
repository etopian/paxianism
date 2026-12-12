<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The private audio is handed to nginx instead of being streamed from
 * PHP (see `App\Http\Controllers\AudioStreamController` and
 * `docker/resources/nginx/laravel.conf`).
 *
 * The controller still owns the VISIBILITY rules -- nginx only ever
 * serves a file the controller already authorised -- so these tests
 * pin both halves: the handoff header for an authorised request, and
 * the 404 for everybody else.
 */
class AudioAccelRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The audio of a new upload lives on the PRIVATE `tracks`
        // disk; the fake keeps the file out of the developer's real
        // storage.
        Storage::fake('tracks');
        Storage::fake('public');
    }

    private function makeTrack(bool $isPublic = true, string $audioPath = 'audio/accel-test.wav'): Track
    {
        $user = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => $audioPath,
            'mime_type' => 'audio/wav',
            'is_public' => $isPublic,
        ]);

        Storage::disk('tracks')->makeDirectory(dirname($audioPath));
        AudioFixture::sineWav(Storage::disk('tracks')->path($audioPath), durationSeconds: 1);

        return $track;
    }

    public function test_it_hands_the_file_to_nginx_with_x_accel_redirect(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack();

        $response = $this->get(AudioUrl::stream($track));

        $response->assertOk();
        $response->assertHeader('X-Accel-Redirect', '/protected-audio/audio/accel-test.wav');
        $response->assertHeader('Content-Type', 'audio/wav');
        // nginx takes the file from the disk: PHP sends no bytes and
        // claims no length of its own.
        $this->assertSame('', $response->getContent());
        $this->assertFalse($response->headers->has('Content-Length'));
    }

    public function test_the_handoff_keeps_the_cache_control_of_a_public_track(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack();

        $response = $this->get(AudioUrl::stream($track));

        $response->assertHeader('Cache-Control', 'immutable, max-age=86400, public');
    }

    public function test_a_private_track_is_still_404_for_a_stranger(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack(isPublic: false);

        $this->get(AudioUrl::stream($track))->assertNotFound();
    }

    public function test_a_private_track_is_handed_to_nginx_for_its_owner(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack(isPublic: false);

        $response = $this->actingAs($track->persona->owner())
            ->get(AudioUrl::stream($track));

        $response->assertOk();
        $response->assertHeader('X-Accel-Redirect', '/protected-audio/audio/accel-test.wav');
        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_a_download_keeps_its_attachment_disposition(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack();

        $response = $this->get(AudioUrl::download($track));

        $response->assertOk();
        // A download goes through the SECOND internal location: the
        // stream one is shaped with `limit_rate`, and somebody who is
        // allowed to save a track should get it at their line speed.
        $response->assertHeader('X-Accel-Redirect', '/protected-audio-download/audio/accel-test.wav');
        $this->assertStringContainsString(
            'attachment;',
            $response->headers->get('Content-Disposition', ''),
        );
        $this->assertStringContainsString(
            $track->slug.'.wav',
            $response->headers->get('Content-Disposition', ''),
        );
    }

    public function test_the_uri_segments_are_url_encoded(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack(audioPath: 'audio/a file & more.wav');

        $response = $this->get(AudioUrl::stream($track));

        $response->assertOk();
        $response->assertHeader(
            'X-Accel-Redirect',
            '/protected-audio/audio/a%20file%20%26%20more.wav',
        );
    }

    public function test_a_traversal_path_is_never_handed_to_nginx(): void
    {
        config(['media.accel.enabled' => true]);

        // A hostile `audio_path` must not be able to talk the internal
        // location into resolving outside the private directory: the
        // controller refuses the path altogether (404, no handoff).
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/../../etc/passwd',
            'mime_type' => 'audio/wav',
            'is_public' => true,
        ]);

        $response = $this->get(AudioUrl::stream($track));

        $response->assertNotFound();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
    }

    public function test_audio_on_the_public_disk_is_streamed_from_php(): void
    {
        config(['media.accel.enabled' => true]);

        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/legacy.wav',
            'mime_type' => 'audio/wav',
            'is_public' => true,
        ]);

        Storage::disk('public')->makeDirectory('audio');
        AudioFixture::sineWav(Storage::disk('public')->path('audio/legacy.wav'), durationSeconds: 1);

        $response = $this->get(AudioUrl::stream($track));

        // The internal location aliases the PRIVATE disk only, so a
        // track that has not been migrated yet keeps the PHP stream.
        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_the_handoff_is_off_by_default(): void
    {
        $track = $this->makeTrack();

        $response = $this->get(AudioUrl::stream($track));

        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_the_prefix_is_configurable(): void
    {
        config([
            'media.accel.enabled' => true,
            'media.accel.prefix' => '/internal-audio/',
        ]);

        $track = $this->makeTrack();

        $this->get(AudioUrl::stream($track))
            ->assertHeader('X-Accel-Redirect', '/internal-audio/audio/accel-test.wav');
    }

    public function test_a_download_is_never_cached(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makeTrack();

        $response = $this->get(AudioUrl::download($track));

        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_download_prefix_falls_back_to_the_stream_prefix(): void
    {
        // A stack that only carries ONE internal location can point
        // both at it: the download is then shaped like the stream.
        config([
            'media.accel.enabled' => true,
            'media.accel.prefix' => '/internal-audio/',
            'media.accel.download_prefix' => '/internal-audio/',
        ]);

        $track = $this->makeTrack();

        $this->get(AudioUrl::download($track))
            ->assertHeader('X-Accel-Redirect', '/internal-audio/audio/accel-test.wav');
    }

    // -----------------------------------------------------------------
    // The peaks JSON (the other endpoint under /audio/)
    // -----------------------------------------------------------------

    private function makePeaksTrack(bool $isPublic = true, string $waveformPath = 'audio/7/peaks.json'): Track
    {
        $user = User::factory()->create();

        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/accel-test.wav',
            'mime_type' => 'audio/wav',
            'waveform_path' => $waveformPath,
            'is_public' => $isPublic,
        ]);

        Storage::disk('tracks')->makeDirectory(dirname($waveformPath));
        Storage::disk('tracks')->put($waveformPath, json_encode(['peaks' => [0.1, 0.2]]));

        return $track;
    }

    public function test_the_peaks_are_not_handed_to_nginx_any_more(): void
    {
        // The peaks are answered from the APPLICATION CACHE (see
        // `PeaksCacheTest`), so there is nothing left for nginx to
        // deliver: the body travels with the response and the
        // handoff header must be gone.
        config(['media.accel.enabled' => true]);

        $track = $this->makePeaksTrack();

        $response = $this->get(route('audio.peaks', ['track' => $track->slug]));

        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $response->assertHeader('Content-Type', 'application/json');
        $this->assertSame(['peaks' => [0.1, 0.2]], json_decode((string) $response->getContent(), true));
    }

    public function test_the_peaks_of_a_private_track_stay_404_for_a_stranger(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makePeaksTrack(isPublic: false);

        $this->get(route('audio.peaks', ['track' => $track->slug]))->assertNotFound();
    }

    public function test_the_peaks_are_read_from_php_when_the_handoff_is_off(): void
    {
        $track = $this->makePeaksTrack();

        $response = $this->get(route('audio.peaks', ['track' => $track->slug]));

        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $response->assertHeader('Content-Type', 'application/json');
    }

    public function test_peaks_on_the_public_disk_are_read_from_php(): void
    {
        config(['media.accel.enabled' => true]);

        $track = $this->makePeaksTrack();

        // Move the file to the public disk: the internal location
        // aliases the private one only.
        Storage::disk('public')->makeDirectory('audio/7');
        Storage::disk('public')->put('audio/7/peaks.json', Storage::disk('tracks')->get('audio/7/peaks.json'));
        Storage::disk('tracks')->delete('audio/7/peaks.json');

        $response = $this->get(route('audio.peaks', ['track' => $track->slug]));

        $response->assertOk();
        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
    }
}
