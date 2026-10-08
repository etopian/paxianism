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
        return UploadedFile::fake()->create($audioName, $sizeKb, $mime);
    }

    private function fakeCover(string $name = 'cover.jpg', int $sizeKb = 50, string $mime = 'image/jpeg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 500, 500)->mimeType($mime);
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
}
