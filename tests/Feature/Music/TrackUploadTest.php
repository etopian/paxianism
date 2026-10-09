<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Jobs\ProcessTrackAudio;
use App\Livewire\Tracks\Upload as TrackUpload;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TrackUploadTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAudio(string $audioName = 'beat.mp3', int $sizeKb = 100, string $mime = 'audio/mpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->create($audioName, $sizeKb, $mime);

        // `create()` only reports a fake size — the underlying
        // tmpfile is empty. The post-store size check in
        // Upload::save() would then trip on a 0-byte stored file.
        // We pad the temp file with the requested number of bytes
        // so `Storage::fake('public')` ends up with content too.
        file_put_contents($file->getRealPath(), str_repeat('a', $sizeKb * 1024));

        return $file;
    }

    private function fakeCover(string $name = 'cover.jpg', int $sizeKb = 50, string $mime = 'image/jpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 500, 500)->mimeType($mime);
        file_put_contents($file->getRealPath(), str_repeat('b', $sizeKb * 1024));

        return $file;
    }

    public function test_guests_cannot_upload(): void
    {
        $response = $this->get(route('tracks.upload'));

        $response->assertRedirect(route('login'));
    }

    public function test_happy_path_persists_track_and_files_on_disk(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();
        $audio = $this->fakeAudio();
        $cover = $this->fakeCover();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $audio)
            ->set('cover', $cover)
            ->set('title', 'Sunset Drive')
            ->set('description', 'A warm lo-fi cut.')
            ->set('tags', 'lofi, chill, sunset, chill') // intentional dup + whitespace
            ->set('isPublic', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('tracks.show', ['track' => 'sunset-drive']));

        $track = Track::first();
        $this->assertNotNull($track);
        $this->assertSame('Sunset Drive', $track->title);
        $this->assertSame('A warm lo-fi cut.', $track->description);
        $this->assertSame($user->id, $track->user_id);
        $this->assertSame('sunset-drive', $track->slug);
        $this->assertSame('audio/mpeg', $track->mime_type);
        $this->assertSame($audio->getSize(), $track->size_bytes);
        $this->assertTrue($track->is_public);
        $this->assertSame(['lofi', 'chill', 'sunset'], $track->tags);

        Storage::disk('public')->assertExists($track->audio_path);
        $this->assertNotNull($track->cover_image_path);
        Storage::disk('public')->assertExists($track->cover_image_path);
    }

    public function test_it_redirects_to_the_track_page_after_upload(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Test Track')
            ->call('save')
            ->assertRedirect(route('tracks.show', ['track' => 'test-track']));
    }

    public function test_it_increments_user_tracks_count(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();
        $this->assertSame(0, $user->fresh()->tracks_count);

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Count Test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, $user->fresh()->tracks_count);
    }

    public function test_job_is_dispatched_with_the_track_id(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Job Test')
            ->call('save');

        Bus::assertDispatched(ProcessTrackAudio::class, function (ProcessTrackAudio $job): bool {
            return $job->trackId === Track::first()->id;
        });
    }

    public function test_it_rejects_disallowed_audio_mimes(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            // .mp3 extension with a text/plain MIME — the rule must reject
            // this regardless of the client-supplied filename.
            ->set('audio', $this->fakeAudio('beat.mp3', 100, 'text/plain'))
            ->set('title', 'Bad MIME')
            ->call('save')
            ->assertHasErrors(['audio']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_rejects_oversized_audio(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();
        // config('media.audio.max_bytes') defaults to 50 MB = 51200 KB.
        // 60 MB exceeds it.
        $oversized = $this->fakeAudio('huge.mp3', 60 * 1024, 'audio/mpeg');

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $oversized)
            ->set('title', 'Big File')
            ->call('save')
            ->assertHasErrors(['audio']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_requires_a_title(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_rejects_disallowed_cover_mime(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();
        // .jpg extension with a gif MIME — same trick as the audio test.
        $gifCover = UploadedFile::fake()->image('cover.jpg', 500, 500)->mimeType('image/gif');

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('cover', $gifCover)
            ->set('title', 'Bad Cover')
            ->call('save')
            ->assertHasErrors(['cover']);
    }

    public function test_cover_is_optional(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'No Cover')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::first();
        $this->assertNull($track->cover_image_path);
    }

    public function test_description_and_tags_are_optional(): void
    {
        Storage::fake('public');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Bare Minimum')
            ->set('description', '')
            ->set('tags', '')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::first();
        $this->assertNull($track->description);
        $this->assertSame([], $track->tags);
    }

    public function test_verify_file_persisted_throws_when_file_missing(): void
    {
        Storage::fake('public');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/could not be saved to disk/');

        $component = new TrackUpload;
        $component->verifyFilePersisted('audio/does-not-exist.mp3', 100, 'audio file');
    }

    public function test_verify_file_persisted_throws_when_size_mismatches(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('audio/short.mp3', 'tiny');

        $component = new TrackUpload;
        try {
            $component->verifyFilePersisted('audio/short.mp3', 9999, 'audio file');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            // The partial file should be removed so it doesn't
            // masquerade as a valid upload later.
            $this->assertFalse(
                Storage::disk('public')->exists('audio/short.mp3'),
                'Size-mismatched file should be removed from disk.',
            );
            $this->assertStringContainsString('corrupt', $e->getMessage());
        }
    }

    public function test_verify_file_persisted_succeeds_when_size_matches(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('audio/ok.mp3', str_repeat('a', 1024));

        $component = new TrackUpload;
        $component->verifyFilePersisted('audio/ok.mp3', 1024, 'audio file');

        // No exception = success. File should still be there.
        $this->assertTrue(Storage::disk('public')->exists('audio/ok.mp3'));
    }

    public function test_upload_does_not_delete_existing_audio_files(): void
    {
        // Regression: the user lost their audio library because
        // something outside the app emptied the public disk. The
        // upload flow itself must NEVER touch any other file on
        // the public disk.
        Storage::fake('public');
        Bus::fake();

        // Pre-existing file that must survive the upload.
        $existing = 'audio/already-here.mp3';
        Storage::disk('public')->put($existing, str_repeat('z', 4096));

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'New Track')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::first();
        $this->assertNotSame($existing, $track->audio_path);
        $this->assertTrue(
            Storage::disk('public')->exists($existing),
            'Upload must not delete pre-existing files in the public disk.',
        );
    }

    public function test_upload_with_corrupt_cover_deletes_partial_file_and_throws(): void
    {
        // Even if the audio store succeeds, a corrupt cover must
        // not leave a partial file behind. The verify step deletes
        // the partial cover, then throws.
        Storage::fake('public');
        Bus::fake();

        // Direct unit test of the verify helper, since the fake
        // disk + Livewire plumbing makes the size mismatch hard
        // to inject reliably from a feature test.
        Storage::disk('public')->put('covers/partial.jpg', 'tiny');

        $component = new TrackUpload;
        try {
            $component->verifyFilePersisted('covers/partial.jpg', 99999, 'cover image');
            $this->fail('Expected RuntimeException.');
        } catch (\RuntimeException) {
            $this->assertFalse(
                Storage::disk('public')->exists('covers/partial.jpg'),
                'Partial cover should be removed on size mismatch.',
            );
        }
    }
}
