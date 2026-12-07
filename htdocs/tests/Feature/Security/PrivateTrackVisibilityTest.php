<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\Player\GlobalPlayer;
use App\Livewire\Tracks\LyricsModal;
use App\Livewire\Tracks\ShareModal;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Cross-user / cross-guest access tests (checklist §11).
 *
 * Every test here tries to reach data that belongs to somebody
 * else. They are the regression net for the security audit in
 * `docs/SECURITY_AUDIT.md` -- if one of them starts failing, a
 * visibility rule was broken.
 */
class PrivateTrackVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function privateTrack(User $owner, array $attributes = []): Track
    {
        return Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'title' => 'Secret Song Title',
            'slug' => 'secret-song-title',
            'is_public' => false,
            ...$attributes,
        ]);
    }

    public function test_a_guest_cannot_read_a_private_track_summary(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner, ['duration_ms' => 123000]);

        $player = Livewire::test(GlobalPlayer::class);

        $this->assertNull($player->instance()->trackSummary($track->id));
        $this->assertNull($player->instance()->audioUrl($track->id));
    }

    public function test_a_guest_cannot_read_a_private_track_peaks_url(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner, [
            'waveform_path' => 'audio/secret.peaks.json',
        ]);

        $player = Livewire::test(GlobalPlayer::class);

        $this->assertNull($player->instance()->peaksUrl($track->id));
    }

    public function test_another_user_cannot_read_a_private_track_summary(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $track = $this->privateTrack($owner);

        $this->actingAs($other);

        $player = Livewire::test(GlobalPlayer::class);

        $this->assertNull($player->instance()->trackSummary($track->id));
    }

    public function test_the_owner_can_read_their_own_private_track_summary(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner);

        $this->actingAs($owner);

        $player = Livewire::test(GlobalPlayer::class);

        $summary = $player->instance()->trackSummary($track->id);

        $this->assertNotNull($summary);
        $this->assertSame('Secret Song Title', $summary['title']);
    }

    public function test_a_public_track_summary_is_still_readable(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'title' => 'Public Song',
            'slug' => 'public-song',
            'is_public' => true,
        ]);

        $player = Livewire::test(GlobalPlayer::class);

        $summary = $player->instance()->trackSummary($track->id);

        $this->assertNotNull($summary);
        $this->assertSame('Public Song', $summary['title']);
    }

    public function test_a_guest_cannot_open_the_lyrics_of_a_private_track(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner, ['lyrics' => 'secret lyrics here']);

        $modal = Livewire::test(LyricsModal::class);
        $modal->call('openLyrics', $track->id);

        $this->assertFalse($modal->instance()->open);
        $this->assertNull($modal->instance()->lyrics);
    }

    public function test_the_owner_can_open_the_lyrics_of_their_own_private_track(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner, ['lyrics' => 'secret lyrics here']);

        $this->actingAs($owner);

        $modal = Livewire::test(LyricsModal::class);
        $modal->call('openLyrics', $track->id);

        $this->assertTrue($modal->instance()->open);
        $this->assertSame('secret lyrics here', $modal->instance()->lyrics);
    }

    public function test_a_guest_cannot_share_a_private_track(): void
    {
        $owner = User::factory()->create();
        $track = $this->privateTrack($owner);

        $modal = Livewire::test(ShareModal::class);
        $modal->call('openShare', $track->id);

        $this->assertFalse($modal->instance()->open);
        $this->assertNull($modal->instance()->shareUrl);
    }
}
