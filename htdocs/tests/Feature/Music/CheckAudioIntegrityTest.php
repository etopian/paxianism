<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class CheckAudioIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Persona $persona;

    protected function setUp(): void
    {
        parent::setUp();
        // CRITICAL: fake the public disk so the test's writes and
        // tearDown cleanup operate on a sandbox under
        // storage/framework/testing/disks/, not the real
        // storage/app/public/ directory.
        //
        // A previous version of this test used
        // `Storage::disk('public')` directly, which meant the
        // tearDown's `File::deleteDirectory(...->path('audio'))`
        // wiped the user's real audio library. The user lost
        // every uploaded file the first time they ran `composer
        // test` after this test was added. See
        // UploadAuditTest::test_no_test_uses_real_public_disk
        // for the regression guard.
        Storage::fake('public');
        $this->user = User::factory()->create();
        $this->persona = PersonaTest::personaOf($this->user);
    }

    protected function tearDown(): void
    {
        // Fake disk is automatically cleaned up by the framework
        // — the on-disk sandbox under
        // storage/framework/testing/disks/ is wiped between
        // test runs. We deliberately do NOT call
        // `File::deleteDirectory(Storage::disk('public')->...)`
        // here; that pattern was the source of the production
        // file-loss bug (see setUp comment).
        parent::tearDown();
    }

    private function makeIntactTrack(User $user, string $slug = 'intact'): Track
    {
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'slug' => $slug,
            'audio_path' => 'audio/'.$slug.'.wav',
            'waveform_path' => 'audio/'.$user->id.'/peaks.json',
            'cover_image_path' => 'covers/'.$slug.'.jpg',
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        Storage::disk('public')->makeDirectory(dirname($track->waveform_path));
        Storage::disk('public')->makeDirectory(dirname($track->cover_image_path));

        AudioFixture::sineWav(Storage::disk('public')->path($track->audio_path));
        Storage::disk('public')->put($track->waveform_path, '{"peaks":[]}');
        Storage::disk('public')->put($track->cover_image_path, 'jpg-data');

        return $track;
    }

    public function test_reports_clean_when_every_track_is_intact(): void
    {
        $this->makeIntactTrack($this->user, 'one');
        $this->makeIntactTrack($this->user, 'two');

        $this->artisan('tracks:check-audio')
            ->expectsOutputToContain('All tracks are intact. Nothing to do.')
            ->assertSuccessful();
    }

    public function test_lists_orphans_with_expected_disk_path(): void
    {
        $good = $this->makeIntactTrack($this->user, 'good');

        // Orphan: row exists but the audio file was never written
        // (or was deleted externally).
        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'slug' => 'orphan',
            'audio_path' => 'audio/never-written.mp3',
            'waveform_path' => null,
        ]);

        $this->artisan('tracks:check-audio')
            ->expectsOutputToContain('Found 1 orphan track(s)')
            ->expectsOutputToContain('#'.$orphan->id)
            ->expectsOutputToContain('audio/never-written.mp3')
            ->expectsOutputToContain('Re-run with --delete')
            ->assertSuccessful();

        // The intact track should be untouched.
        $this->assertDatabaseHas('tracks', ['id' => $good->id]);
    }

    public function test_delete_flag_removes_orphan_rows(): void
    {
        $this->makeIntactTrack($this->user, 'good');
        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'slug' => 'orphan',
            'audio_path' => 'audio/never-written.mp3',
        ]);

        // --force skips the confirmation prompt so the test runs
        // non-interactively.
        $this->artisan('tracks:check-audio', ['--delete' => true, '--force' => true])
            ->expectsOutputToContain('Deleted 1 orphan row(s)')
            ->assertSuccessful();

        $this->assertDatabaseMissing('tracks', ['id' => $orphan->id]);

        // The intact track is still there.
        $this->assertDatabaseHas('tracks', ['slug' => 'good']);
    }

    public function test_delete_flag_cleans_up_peaks_json(): void
    {
        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'slug' => 'orphan',
            'audio_path' => 'audio/missing.wav',
            'waveform_path' => 'audio/123/peaks.json',
        ]);

        // Write a peaks file for the orphan. The command should
        // clean it up since the audio row is being deleted.
        Storage::disk('public')->makeDirectory('audio/123');
        Storage::disk('public')->put('audio/123/peaks.json', '{"peaks":[]}');
        $this->assertTrue(Storage::disk('public')->exists('audio/123/peaks.json'));

        $this->artisan('tracks:check-audio', ['--delete' => true, '--force' => true])
            ->assertSuccessful();

        $this->assertFalse(Storage::disk('public')->exists('audio/123/peaks.json'));
    }

    public function test_delete_without_force_aborts_on_no(): void
    {
        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'slug' => 'orphan',
            'audio_path' => 'audio/missing.wav',
        ]);

        $this->artisan('tracks:check-audio', ['--delete' => true])
            ->expectsConfirmation(
                'Delete 1 orphan track row(s) and their peaks JSON? Their audio file is already gone, so this is a DB-only cleanup.',
                'no',
            )
            ->expectsOutputToContain('Aborted. No rows deleted.')
            ->assertSuccessful();

        $this->assertDatabaseHas('tracks', ['id' => $orphan->id]);
    }

    public function test_command_never_touches_other_users_files(): void
    {
        // Regression: the --delete path must only remove files
        // belonging to the orphan track, not other users' data.
        $other = User::factory()->create();
        $otherTrack = $this->makeIntactTrack($other, 'unrelated');

        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'slug' => 'orphan',
            'audio_path' => 'audio/never.mp3',
        ]);

        $this->artisan('tracks:check-audio', ['--delete' => true, '--force' => true])
            ->assertSuccessful();

        // Other user's track is untouched.
        $this->assertDatabaseHas('tracks', ['id' => $otherTrack->id]);
        $this->assertTrue(Storage::disk('public')->exists($otherTrack->audio_path));
    }

    public function test_command_handles_empty_library(): void
    {
        $this->artisan('tracks:check-audio')
            ->expectsOutputToContain('No tracks in the database.')
            ->assertSuccessful();
    }

    public function test_user_tracks_count_decrements_when_orphan_deleted(): void
    {
        $this->assertSame(0, $this->persona->fresh()->tracks_count);

        $orphan = Track::factory()->for(PersonaTest::personaOf($this->user))->create([
            'audio_path' => 'audio/missing.wav',
        ]);
        $this->assertSame(1, $this->persona->fresh()->tracks_count);

        $this->artisan('tracks:check-audio', ['--delete' => true, '--force' => true])
            ->assertSuccessful();

        $this->assertSame(0, $this->persona->fresh()->tracks_count);
    }
}
