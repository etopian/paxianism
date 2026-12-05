<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Jobs\ProcessTrackAudio;
use App\Livewire\Actions\ReplaceTrackAudio;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Replacing the audio of a track you own.
 *
 * The flow exists for the case where the track row survived but
 * the recording did not (the upload was rejected before it was
 * written): instead of deleting the track and starting over, the
 * artist uploads the recording again and the track keeps its
 * title, artwork, tags, comments and likes.
 *
 * The same action replaces a recording that IS there (a wrong
 * take, a truncated file).
 *
 * Replacing the audio needs the `reupload-tracks` permission --
 * the `artist` role holds it.
 */
class ReplaceTrackAudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // File storage fakery — invariant: never let a Music test
        // touch the real `storage/app/public/` (or `storage/app/
        // tracks/`) tree. See UploadAuditTest for the guard.
        Storage::fake('public');
        Storage::fake('tracks');

        // The roles and the permissions.
        $this->seed(LaratrustSeeder::class);

        // The waveform is rebuilt by a queued job; the test
        // asserts on the dispatch, it does not run ffmpeg.
        Queue::fake();
    }

    private function artist(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Artist->value);

        return $user->refresh();
    }

    private function fakeAudio(string $name = 'new-take.mp3', int $sizeKb = 100, string $mime = 'audio/mpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->create($name, $sizeKb, $mime);

        // `create()` only REPORTS a fake size -- the underlying
        // tmpfile is empty. The post-store size check in
        // `ReplaceTrackAudio` would then trip on a 0-byte stored
        // file, so the temp file is padded with real bytes.
        file_put_contents($file->getRealPath(), str_repeat('a', $sizeKb * 1024));

        return $file;
    }

    /**
     * A track with its audio already on the `tracks` disk.
     */
    private function trackWithAudio(User $owner, string $path = 'audio/original.mp3'): Track
    {
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'audio_path' => $path,
            'mime_type' => 'audio/mpeg',
            'duration_ms' => 1000,
            'waveform_path' => 'audio/original.peaks.json',
        ]);

        Storage::disk('tracks')->put($path, 'original audio');
        Storage::disk('tracks')->put('audio/original.peaks.json', '{"peaks":[]}');

        return $track;
    }

    public function test_an_artist_can_replace_the_audio_of_their_own_track(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->fakeAudio())
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $track->refresh();

        $this->assertNotSame('audio/original.mp3', $track->audio_path);
        $this->assertSame('audio/mpeg', $track->mime_type);
        $this->assertGreaterThan(0, $track->size_bytes);

        // The new file is on disk, the old one is gone.
        $this->assertTrue(Storage::disk('tracks')->exists($track->audio_path));
        $this->assertFalse(Storage::disk('tracks')->exists('audio/original.mp3'));

        // The peaks belonged to the OLD file, so they are dropped
        // and the track goes back into the "processing" state.
        $this->assertNull($track->waveform_path);
        $this->assertNull($track->duration_ms);
        $this->assertFalse(Storage::disk('tracks')->exists('audio/original.peaks.json'));

        // The waveform is rebuilt in the background.
        Queue::assertPushed(ProcessTrackAudio::class, fn (ProcessTrackAudio $job): bool => $job->trackId === $track->id);
    }

    public function test_the_rest_of_the_track_survives_the_replacement(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);
        $track->update([
            'title' => 'My Song',
            'description' => 'A description',
            'lyrics' => 'La la la',
        ]);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->fakeAudio())
            ->call('replaceAudio');

        $track->refresh();

        $this->assertSame('My Song', $track->title);
        $this->assertSame('A description', $track->description);
        $this->assertSame('La la la', $track->lyrics);
        $this->assertSame(PersonaTest::personaOf($artist)->id, $track->persona_id);
    }

    public function test_a_user_without_the_permission_cannot_replace_the_audio(): void
    {
        $listener = User::factory()->create();
        $track = $this->trackWithAudio($listener);

        $this->expectException(AuthorizationException::class);

        (new ReplaceTrackAudio)->replace($track, $this->fakeAudio());
    }

    public function test_a_user_cannot_replace_the_audio_of_somebody_elses_track(): void
    {
        $artist = $this->artist();
        $stranger = $this->artist();
        $track = $this->trackWithAudio($artist);

        $this->expectException(AuthorizationException::class);

        (new ReplaceTrackAudio)->replace($track, $this->fakeAudio());
    }

    public function test_the_component_refuses_the_replacement_without_the_permission(): void
    {
        $listener = User::factory()->create();
        $track = $this->trackWithAudio($listener);

        Livewire::actingAs($listener)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($listener), 'track' => $track])
            ->set('audioFile', $this->fakeAudio())
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $this->assertSame('audio/original.mp3', $track->refresh()->audio_path);
        Queue::assertNothingPushed();
    }

    public function test_a_file_that_is_not_audio_is_refused(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))
            ->call('replaceAudio')
            ->assertHasErrors('audioFile');

        $this->assertSame('audio/original.mp3', $track->refresh()->audio_path);
        Queue::assertNothingPushed();
    }

    public function test_the_replace_button_is_only_rendered_for_an_artist(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->assertSee('replace-audio-button', escape: false)
            ->assertSee('replace-audio-modal', escape: false);

        $listener = User::factory()->create();
        $listenerTrack = $this->trackWithAudio($listener);

        Livewire::actingAs($listener)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($listener), 'track' => $listenerTrack])
            ->assertDontSee('replace-audio-button', escape: false)
            ->assertDontSee('replace-audio-modal', escape: false);
    }

    public function test_the_banner_offers_the_re_upload_when_the_audio_is_missing(): void
    {
        $artist = $this->artist();

        // The track row exists, the file does not.
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create([
            'audio_path' => 'audio/never-stored.mp3',
            'mime_type' => 'audio/mpeg',
        ]);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->assertSee('banner-replace-audio-button', escape: false);
    }

    public function test_a_track_whose_audio_is_on_the_private_disk_is_not_reported_as_missing(): void
    {
        $artist = $this->artist();

        // The audio lives on the PRIVATE `tracks` disk -- the
        // "is the file missing?" check has to look there (the
        // public disk is only the fallback for the tracks that
        // were uploaded before the move).
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create([
            'audio_path' => 'audio/on-the-private-disk.mp3',
            'mime_type' => 'audio/mpeg',
        ]);

        Storage::disk('tracks')->put('audio/on-the-private-disk.mp3', 'audio');

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->assertSet('audioIsMissing', false)
            ->assertDontSee('Audio unavailable', false);
    }

    public function test_the_missing_audio_message_is_written_for_the_user(): void
    {
        $artist = $this->artist();

        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create([
            'audio_path' => 'audio/never-stored.mp3',
            'mime_type' => 'audio/mpeg',
        ]);

        $html = Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->html();

        // The message must not leak the internals.
        $this->assertStringNotContainsString('upload_max_filesize', $html);
        $this->assertStringNotContainsString('php.ini', $html);
        $this->assertStringNotContainsString('missing on disk', $html);

        // ...and it must say what the user can do about it.
        $this->assertStringContainsString('Upload the recording again', $html);
    }

    public function test_the_re_upload_permission_is_held_by_the_artist(): void
    {
        $permission = Permission::query()
            ->where('name', UserPermission::ReuploadTracks->value)
            ->firstOrFail();

        $artist = Role::query()
            ->where('name', UserRole::Artist->value)
            ->firstOrFail();

        $this->assertTrue(
            $artist->permissions->contains('id', $permission->id),
            'The artist role must hold the reupload-tracks permission.',
        );

        $listener = Role::query()
            ->where('name', UserRole::Listener->value)
            ->firstOrFail();

        $this->assertFalse($listener->permissions->contains('id', $permission->id));
    }
}
