<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Upload;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The stream-key storage layout: `audio/<stream key>/audio.<ext>`.
 *
 * The file's address on the disk mirrors its address on the web, so
 * the nginx `secure_link` location can hand the bytes over without
 * php-fpm. `tracks:rekey-audio-dirs` moves the legacy rows (the
 * random-name flat layout) into the key directories.
 */
class RekeyAudioDirsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_upload_stores_the_audio_under_its_stream_key(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $user = User::factory()->create();

        $audio = UploadedFile::fake()->create('beat.mp3', 100, 'audio/mpeg');
        file_put_contents($audio->getRealPath(), str_repeat('a', 100 * 1024));

        // The processing job needs REAL audio (ffmpeg decodes it); this
        // test is about the storage layout, so the dispatch is faked
        // (the house pattern of `TrackUploadFormTest`).
        Bus::fake();

        $component = Livewire::actingAs($user)
            ->test(Upload::class)
            ->set('audio', $audio)
            ->set('title', 'Layout Track')
            ->set('visibility', 'public')
            ->call('save');

        $component->assertHasNoErrors();

        // The row is HIDDEN by the `processed` global scope (the
        // dispatch is faked, so no waveform is ever written) -- the
        // lookup drops the scopes, like the owner's own redirect
        // binding does.
        $track = Track::query()->withoutGlobalScopes()->where('title', 'Layout Track')->firstOrFail();

        // The stored path IS the stream-key directory.
        $expected = sprintf('audio/%s/audio.mp3', $track->stream_key);

        $this->assertSame($expected, $track->audio_path);
        Storage::disk('tracks')->assertExists($expected);

        // And the stream address serves it (the controller follows
        // the column; the visibility rule stays the authorization).
        $this->actingAs($user)
            ->get(AudioUrl::stream($track))
            ->assertOk();
    }

    public function test_rekey_moves_a_legacy_file_into_its_key_directory(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/legacy0000000000000000000000000000000000000001.mp3',
            'mime_type' => 'audio/mpeg',
            'is_public' => true,
        ]);

        $private = Storage::disk('tracks');
        $private->makeDirectory('audio');
        AudioFixture::sineWav($private->path($track->audio_path), durationSeconds: 1);
        $legacySize = (int) $private->size($track->audio_path);

        $target = sprintf('audio/%s/audio.mp3', $track->stream_key);

        // The dry run changes nothing.
        $this->artisan('tracks:rekey-audio-dirs')->assertExitCode(0);
        $this->assertSame('audio/legacy0000000000000000000000000000000000000001.mp3', $track->fresh()->audio_path);
        $private->assertExists($track->audio_path);
        $private->assertMissing($target);

        // The real run moves the file, repoints the column and
        // retires the original.
        $this->artisan('tracks:rekey-audio-dirs', ['--execute' => true])->assertExitCode(0);

        $track->refresh();
        $this->assertSame($target, $track->audio_path);
        $private->assertExists($target);
        $this->assertSame($legacySize, (int) $private->size($target));
        $private->assertMissing('audio/legacy0000000000000000000000000000000000000001.mp3');

        // And the stream keeps working under the (unchanged) key.
        $this->actingAs($user)
            ->get(AudioUrl::stream($track))
            ->assertOk();
    }

    public function test_rekey_adopts_a_copy_left_by_a_crashed_run(): void
    {
        // An earlier run copied the file but died before the column
        // update. The verified copy is adopted: the column is
        // repointed and the original retired -- a second run must
        // not fail or duplicate anything.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/legacy0000000000000000000000000000000000000002.mp3',
            'mime_type' => 'audio/mpeg',
            'is_public' => true,
        ]);

        $private = Storage::disk('tracks');
        $private->makeDirectory('audio');
        AudioFixture::sineWav($private->path($track->audio_path), durationSeconds: 1);
        $size = (int) $private->size($track->audio_path);

        $target = sprintf('audio/%s/audio.mp3', $track->stream_key);
        $targetDirectory = dirname($target);
        $private->makeDirectory($targetDirectory);
        $private->copy($track->audio_path, $target);

        $this->artisan('tracks:rekey-audio-dirs', ['--execute' => true])->assertExitCode(0);

        $track->refresh();
        $this->assertSame($target, $track->audio_path);
        $this->assertSame($size, (int) $private->size($target));
        $private->assertMissing('audio/legacy0000000000000000000000000000000000000002.mp3');
    }

    public function test_rekey_leaves_a_size_mismatch_untouched(): void
    {
        // A corrupt target (same path, different bytes) must not be
        // adopted -- the original stays and the column stays.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/legacy0000000000000000000000000000000000000003.mp3',
            'mime_type' => 'audio/mpeg',
            'is_public' => true,
        ]);

        $private = Storage::disk('tracks');
        $private->makeDirectory('audio');
        AudioFixture::sineWav($private->path($track->audio_path), durationSeconds: 1);

        $target = sprintf('audio/%s/audio.mp3', $track->stream_key);
        $targetDirectory = dirname($target);
        $private->makeDirectory($targetDirectory);
        $private->put($target, 'not audio at all');

        $this->artisan('tracks:rekey-audio-dirs', ['--execute' => true])
            ->assertExitCode(1);

        $track->refresh();
        $this->assertSame('audio/legacy0000000000000000000000000000000000000003.mp3', $track->audio_path);
        $private->assertExists('audio/legacy0000000000000000000000000000000000000003.mp3');
    }

    public function test_rekey_moves_a_legacy_public_disk_file_too(): void
    {
        // The rows that predate the private-disk move: the audio is
        // on the PUBLIC disk. The rekey takes them straight into the
        // key layout on the private disk (the same safe order as
        // `tracks:migrate-audio-to-private`).
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/legacy0000000000000000000000000000000000000004.mp3',
            'mime_type' => 'audio/mpeg',
            'is_public' => true,
        ]);

        $public = Storage::disk('public');
        $public->makeDirectory('audio');
        $public->put($track->audio_path, str_repeat('a', 4096));

        $private = Storage::disk('tracks');
        $target = sprintf('audio/%s/audio.mp3', $track->stream_key);

        $this->artisan('tracks:rekey-audio-dirs', ['--execute' => true])->assertExitCode(0);

        $track->refresh();
        $this->assertSame($target, $track->audio_path);
        $private->assertExists($target);
        $this->assertSame(4096, (int) $private->size($target));
        $public->assertMissing($track->audio_path);
    }
}
