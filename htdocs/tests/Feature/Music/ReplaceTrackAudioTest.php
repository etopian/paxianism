<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Jobs\ProcessTrackAudio;
use App\Livewire\Actions\ReplaceTrackAudio;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Genre;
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
use Tests\Support\TaggedAudio;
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

    /**
     * An audio file that carries ID3 tags (and optionally an
     * embedded cover).
     *
     * @param  array<string, string>  $tags
     */
    private function taggedAudio(array $tags, ?string $cover = null): UploadedFile
    {
        $directory = storage_path('app/testing/audio-fixtures');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = TaggedAudio::withTags(
            $directory.'/replace-'.md5(serialize([$tags, $cover])).'.mp3',
            $tags,
            $cover,
        );

        $file = UploadedFile::fake()->create(basename($path), 100, 'audio/mpeg');

        // The fake only REPORTS its size -- the temp file is empty.
        // The post-store size check in `ReplaceTrackAudio` would trip
        // on a shorter stored file, so the bytes are padded to the
        // size the fake declares.
        $bytes = (string) file_get_contents($path);
        file_put_contents(
            $file->getRealPath(),
            $bytes.str_repeat("\x00", max(0, $file->getSize() - strlen($bytes))),
        );

        return $file;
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

    public function test_the_file_metadata_can_fill_the_track_fields(): void
    {
        // The "use the file's metadata" checkbox: the new file
        // carries its own title, its artist, its genre and an
        // embedded album art, and they land on the track.
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);
        $genre = Genre::factory()->create(['name' => 'Electronic', 'slug' => 'electronic']);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->taggedAudio([
                'TIT2' => 'Midnight Drive',
                'TPE1' => 'Ali Hassan',
                'TCON' => 'Electronic',
            ], TaggedAudio::coverBytes()))
            ->set('useFileMetadata', true)
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $track->refresh();

        $this->assertSame('Midnight Drive', $track->title);
        $this->assertSame(['Ali Hassan'], $track->artists);
        $this->assertSame($genre->id, $track->primary_genre_id);

        // The pivot mirrors the primary genre.
        $this->assertTrue($track->genres()->whereKey($genre->id)->exists());

        // The embedded artwork became the cover -- with its
        // thumbnail and its extracted colors.
        $this->assertNotNull($track->cover_image_path);
        $this->assertNotNull($track->cover_thumb_path);
        Storage::disk('public')->assertExists($track->cover_image_path);
        Storage::disk('public')->assertExists($track->cover_thumb_path);
        $this->assertNotNull($track->cover_colors);
    }

    public function test_the_file_metadata_is_ignored_when_the_checkbox_is_off(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);
        $track->forceFill(['title' => 'The original title'])->save();

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->taggedAudio([
                'TIT2' => 'Midnight Drive',
                'TPE1' => 'Ali Hassan',
            ], TaggedAudio::coverBytes()))
            ->set('useFileMetadata', false)
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $track->refresh();

        // The track keeps its own fields.
        $this->assertSame('The original title', $track->title);
        $this->assertNull($track->artists);
        $this->assertNull($track->cover_image_path);
    }

    public function test_the_modal_carries_the_metadata_checkbox(): void
    {
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);

        $html = (string) Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="replace-audio-use-metadata"', $html);
        $this->assertStringContainsString('wire:model="useFileMetadata"', $html);
    }

    public function test_a_file_without_artwork_still_fills_the_fields(): void
    {
        // The artwork is the OPTIONAL part of the metadata: a file
        // that carries only tags still fills the title, the artist
        // and the genre.
        $artist = $this->artist();
        $track = $this->trackWithAudio($artist);

        Livewire::actingAs($artist)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->taggedAudio([
                'TIT2' => 'Tagged Only',
                'TPE1' => 'Ali Hassan',
            ]))
            ->set('useFileMetadata', true)
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $track->refresh();

        $this->assertSame('Tagged Only', $track->title);
        $this->assertSame(['Ali Hassan'], $track->artists);

        // No artwork in the file, so the track keeps its own cover
        // (there was none).
        $this->assertNull($track->cover_image_path);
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
