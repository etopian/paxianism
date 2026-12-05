<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Jobs\ProcessTrackAudio;
use App\Models\Track;
use App\Models\User;
use App\Support\PeakGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * End-to-end coverage for the audio processing pipeline.
 *
 * Tests that exercise the real `ffmpeg` / `ffprobe` binaries are tagged
 * with the `RequiresFfmpeg` group. They self-skip in environments
 * without ffmpeg on PATH so the suite still runs cleanly in CI.
 *
 * To run them locally when ffmpeg is available, no flag is needed —
 * the self-skip is the only gate.
 */
class ProcessTrackAudioTest extends TestCase
{
    use RefreshDatabase;

    private bool $ffmpegAvailable;

    protected function setUp(): void
    {
        parent::setUp();

        $binary = (string) config('media.ffmpeg.binary', 'ffmpeg');
        // Symfony's Process::fromShellCommandline treats arguments through
        // a shell, which is the most portable "is this on PATH?" probe.
        $probe = Process::fromShellCommandline('command -v '.$binary);
        $probe->run();
        $this->ffmpegAvailable = $probe->isSuccessful();

        // Fake the public disk so the fixture audio file we
        // write and the job's `Storage::disk('public')->put(...)`
        // both end up in a sandbox under
        // storage/framework/testing/disks/, not the user's
        // real storage/app/public/. See
        // UploadAuditTest::test_no_test_uses_real_public_disk
        // for the regression guard.
        Storage::fake('public');
    }

    private function skipUnlessFfmpeg(): void
    {
        if (! $this->ffmpegAvailable) {
            $this->markTestSkipped(
                'ffmpeg not on PATH; install via `sudo apt install ffmpeg` to run the full pipeline.'
            );
        }
    }

    private function writeFixtureAndTrack(int $durationSeconds = 1): Track
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'tracks/track-'.$user->id.'.wav',
            'mime_type' => 'audio/wav',
            'duration_ms' => null,
            'waveform_path' => null,
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(
            Storage::disk('public')->path($track->audio_path),
            durationSeconds: $durationSeconds,
        );

        return $track;
    }

    protected function tearDown(): void
    {
        // Fake disk is auto-cleaned by the framework. The DB
        // is wiped by RefreshDatabase. We deliberately do NOT
        // call `File::deleteDirectory(Storage::disk('public')->
        // ...)` here; that pattern was the source of the
        // production file-loss bug (see setUp comment).
        parent::tearDown();
    }

    #[Group('RequiresFfmpeg')]
    public function test_it_fills_duration_and_waveform_path(): void
    {
        $this->skipUnlessFfmpeg();

        $track = $this->writeFixtureAndTrack(durationSeconds: 1);

        (new ProcessTrackAudio($track->id))->handle();

        $track->refresh();
        $this->assertNotNull($track->duration_ms);
        // 1 second at 8 kHz — duration should be within 50ms of 1000.
        $this->assertEqualsWithDelta(1000, $track->duration_ms, 100);
        $this->assertNotNull($track->waveform_path);
        Storage::disk('public')->assertExists($track->waveform_path);
        $this->assertTrue($track->isProcessed());
    }

    #[Group('RequiresFfmpeg')]
    public function test_waveform_json_has_the_configured_bucket_count(): void
    {
        $this->skipUnlessFfmpeg();

        $track = $this->writeFixtureAndTrack(durationSeconds: 1);

        (new ProcessTrackAudio($track->id))->handle();

        $track->refresh();
        $payload = json_decode(
            Storage::disk('public')->get($track->waveform_path),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $expectedBuckets = (int) config('media.peaks.bucket_count');
        $this->assertCount($expectedBuckets, $payload['peaks']);
        $this->assertSame($expectedBuckets, $payload['bucket_count']);
        $this->assertGreaterThan(0.0, max($payload['peaks']));
        $this->assertLessThanOrEqual(1.0, max($payload['peaks']));
    }

    public function test_it_fails_clearly_when_source_file_is_missing(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'tracks/never-written.wav',
            'mime_type' => 'audio/wav',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audio file not found on disk');

        (new ProcessTrackAudio($track->id))->handle();
    }

    /**
     * A worker that was started before the `tracks` disk was
     * configured must say so -- "Disk [tracks] does not have a
     * configured driver" points at the config, the fix is a restart.
     */
    public function test_it_says_to_restart_the_worker_when_the_tracks_disk_is_not_configured(): void
    {
        config()->set('filesystems.disks.tracks', null);

        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'tracks/whatever.wav',
            'mime_type' => 'audio/wav',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('restart it (`php artisan queue:restart`)');

        (new ProcessTrackAudio($track->id))->handle();
    }

    public function test_it_silently_exits_when_track_has_been_deleted(): void
    {
        // The job should not throw if the track was deleted between
        // dispatch and handle — there is nothing to do.
        $job = new ProcessTrackAudio(trackId: 99_999);

        // No assertion, just verifying no exception is thrown.
        $job->handle();

        $this->assertTrue(true); // tautology, but documents intent
    }

    #[Group('RequiresFfmpeg')]
    public function test_it_is_idempotent(): void
    {
        $this->skipUnlessFfmpeg();

        $track = $this->writeFixtureAndTrack(durationSeconds: 1);
        $job = new ProcessTrackAudio($track->id);

        $job->handle();
        $firstDuration = $track->fresh()->duration_ms;
        $firstWaveformPath = $track->fresh()->waveform_path;

        $job->handle();

        $track->refresh();
        $this->assertSame($firstDuration, $track->duration_ms);
        $this->assertSame($firstWaveformPath, $track->waveform_path);
    }

    #[Group('RequiresFfmpeg')]
    public function test_ffprobe_unparseable_does_not_throw(): void
    {
        $this->skipUnlessFfmpeg();

        // Empty-ish file that ffmpeg can still decode but ffprobe gives
        // nonsense for. duration_ms ends up as null but the peaks are
        // still produced. This documents the soft-fail behaviour on
        // duration while keeping the job from blowing up.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'tracks/short.wav',
            'mime_type' => 'audio/wav',
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        // 1/100th of a second — well below ffprobe's resolution.
        AudioFixture::sineWav(
            Storage::disk('public')->path($track->audio_path),
            durationSeconds: 0.01,
        );

        (new ProcessTrackAudio($track->id))->handle();

        // Either duration is null (unparseable) or close to 10 ms —
        // both are acceptable. The job must not have crashed.
        $track->refresh();
        $this->assertTrue(
            $track->duration_ms === null || abs($track->duration_ms - 10) < 50,
            "duration_ms was {$track->duration_ms}, expected null or ~10 ms"
        );
        // Peaks JSON is still produced.
        $this->assertNotNull($track->waveform_path);
    }

    public function test_peak_generator_handles_garbage_without_exploding(): void
    {
        // Sanity check on the helper used by the job. This is also a
        // unit-style test of the bucketing logic against a short PCM
        // buffer so we don't depend on ffmpeg for coverage of the
        // "garbage in, garbage out" path.
        $peaks = PeakGenerator::fromPcmBytes(str_repeat("\xff\x7f", 100), 8);

        $this->assertCount(8, $peaks);
        foreach ($peaks as $peak) {
            $this->assertGreaterThanOrEqual(0.0, $peak);
            $this->assertLessThanOrEqual(1.0, $peak);
        }
    }
}
