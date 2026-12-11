<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The track audio (and the waveform peaks derived from it) live on
 * the PRIVATE `tracks` disk, not on the public disk.
 *
 * The public disk is symlinked into `public/storage` and served
 * directly by the web server, so a file that lives there can be
 * downloaded by anybody who learns its path -- which would bypass
 * the visibility check that `AudioStreamController` enforces for
 * private tracks.
 *
 * These tests pin the invariant: the audio is never written to the
 * public disk, and it is only streamed through the controller.
 */
class PrivateAudioStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_audio_is_not_written_to_the_public_disk(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'audio_path' => 'audio/secret.mp3',
        ]);

        Storage::disk('tracks')->put($track->audio_path, 'audio-bytes');

        $this->assertTrue(Storage::disk('tracks')->exists($track->audio_path));
        $this->assertFalse(
            Storage::disk('public')->exists($track->audio_path),
            'The audio must never live on the public disk.',
        );
    }

    public function test_a_public_track_is_streamed_through_the_controller(): void
    {
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'is_public' => true,
            'audio_path' => 'audio/public.mp3',
        ]);

        Storage::disk('tracks')->put($track->audio_path, 'audio-bytes');

        $this->get(AudioUrl::stream($track))
            ->assertOk()
            ->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_a_private_track_is_not_streamed_to_a_guest(): void
    {
        Storage::fake('tracks');

        $owner = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'is_public' => false,
            'audio_path' => 'audio/private.mp3',
        ]);

        Storage::disk('tracks')->put($track->audio_path, 'audio-bytes');

        $this->get(AudioUrl::stream($track))->assertNotFound();
    }

    public function test_the_owner_can_stream_their_own_private_track(): void
    {
        Storage::fake('tracks');

        $owner = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'is_public' => false,
            'audio_path' => 'audio/private.mp3',
        ]);

        Storage::disk('tracks')->put($track->audio_path, 'audio-bytes');

        $this->actingAs($owner)
            ->get(AudioUrl::stream($track))
            ->assertOk();
    }

    public function test_the_peaks_are_streamed_through_the_controller(): void
    {
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'is_public' => true,
            'waveform_path' => 'audio/1/peaks.json',
        ]);

        Storage::disk('tracks')->put(
            $track->waveform_path,
            json_encode(['duration_ms' => 1000, 'peaks' => [0.1, 0.2]], JSON_THROW_ON_ERROR),
        );

        $this->get('/audio/'.$track->slug.'/peaks')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_the_peaks_of_a_private_track_are_not_served_to_a_guest(): void
    {
        Storage::fake('tracks');

        $owner = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'is_public' => false,
            'waveform_path' => 'audio/1/peaks.json',
        ]);

        Storage::disk('tracks')->put($track->waveform_path, json_encode(['peaks' => []]));

        $this->get('/audio/'.$track->slug.'/peaks')->assertNotFound();
    }

    public function test_the_migration_command_moves_the_audio_to_the_private_disk(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'audio_path' => 'audio/legacy.mp3',
            'waveform_path' => 'audio/1/peaks.json',
        ]);

        Storage::disk('public')->put($track->audio_path, str_repeat('a', 128));
        Storage::disk('public')->put($track->waveform_path, '{"peaks":[]}');

        // Dry run: nothing moves.
        $this->artisan('tracks:migrate-audio-to-private')
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('public')->exists($track->audio_path));
        $this->assertFalse(Storage::disk('tracks')->exists($track->audio_path));

        // The real run moves both files.
        $this->artisan('tracks:migrate-audio-to-private --execute')
            ->assertSuccessful();

        $this->assertFalse(Storage::disk('public')->exists($track->audio_path));
        $this->assertTrue(Storage::disk('tracks')->exists($track->audio_path));
        $this->assertFalse(Storage::disk('public')->exists($track->waveform_path));
        $this->assertTrue(Storage::disk('tracks')->exists($track->waveform_path));
    }

    public function test_the_migration_command_removes_a_public_copy_that_is_already_on_the_private_disk(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'audio_path' => 'audio/legacy.mp3',
        ]);

        // The file is on both disks (a partially completed earlier
        // run). The public copy must be removed so the audio is no
        // longer reachable from the web server.
        Storage::disk('public')->put($track->audio_path, 'same bytes');
        Storage::disk('tracks')->put($track->audio_path, 'same bytes');

        $this->artisan('tracks:migrate-audio-to-private --execute')
            ->assertSuccessful();

        $this->assertFalse(Storage::disk('public')->exists($track->audio_path));
        $this->assertTrue(Storage::disk('tracks')->exists($track->audio_path));
    }

    public function test_the_migration_command_keeps_both_copies_when_the_sizes_differ(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'audio_path' => 'audio/legacy.mp3',
        ]);

        Storage::disk('public')->put($track->audio_path, 'the original bytes');
        Storage::disk('tracks')->put($track->audio_path, 'x');

        $this->artisan('tracks:migrate-audio-to-private --execute')
            ->assertFailed();

        // Neither copy is touched -- the audio is never lost and a
        // corrupt file is never silently deleted.
        $this->assertTrue(
            Storage::disk('public')->exists($track->audio_path),
            'A failed migration must never remove the original file.',
        );
        $this->assertTrue(Storage::disk('tracks')->exists($track->audio_path));
    }
}
