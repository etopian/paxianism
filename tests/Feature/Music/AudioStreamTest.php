<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\TestCase;

class AudioStreamTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(bool $isPublic = true, string $mime = 'audio/wav'): Track
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'audio_path' => 'tracks/stream-'.$user->id.'.wav',
            'mime_type' => $mime,
            'is_public' => $isPublic,
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(
            Storage::disk('public')->path($track->audio_path),
            durationSeconds: 1,
        );

        return $track;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Storage::disk('public')->path('tracks'));
        parent::tearDown();
    }

    public function test_public_track_streams_with_200(): void
    {
        $track = $this->makeTrack();

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'audio/wav');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_range_request_returns_206_partial_content(): void
    {
        $track = $this->makeTrack();
        $size = filesize(Storage::disk('public')->path($track->audio_path));

        $response = $this->withHeader('Range', 'bytes=0-1023')
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertStatus(206);
        $response->assertHeader('Content-Range', "bytes 0-1023/{$size}");
        $response->assertHeader('Accept-Ranges', 'bytes');
        // 1024 bytes of content for the first KB
        $this->assertSame(1024, strlen($response->streamedContent()));
    }

    public function test_private_track_returns_404_to_non_owner(): void
    {
        $track = $this->makeTrack(isPublic: false);

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertNotFound();
    }

    public function test_private_track_returns_200_to_owner(): void
    {
        $track = $this->makeTrack(isPublic: false);

        $response = $this->actingAs($track->user)
            ->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertOk();
    }

    public function test_missing_audio_file_returns_404(): void
    {
        $track = Track::factory()->create([
            'audio_path' => 'tracks/never-written.wav',
            'mime_type' => 'audio/wav',
        ]);

        $response = $this->get(route('audio.stream', ['track' => $track->slug]));

        $response->assertNotFound();
    }

    public function test_unknown_slug_returns_404(): void
    {
        $response = $this->get(route('audio.stream', ['track' => 'does-not-exist']));

        $response->assertNotFound();
    }
}
