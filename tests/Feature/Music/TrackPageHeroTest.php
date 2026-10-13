<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrackPageHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_page_passes_cover_image_url_to_waveform(): void
    {
        // The track-page hero waveform accepts
        // a `coverImageUrl` config so the
        // `cardWaveform` factory can extract
        // the dominant color via color-thief
        // and re-tint the bars. The Blade view
        // must pass the track's cover image
        // URL (when one exists) into the
        // Alpine factory's config.
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/test.jpg',
        ]);

        $html = Livewire::test(TracksShow::class, ['track' => $track])
            ->html();

        $this->assertStringContainsString('coverImageUrl', $html);
        $this->assertStringContainsString('covers/test.jpg', $html);
    }

    public function test_track_page_passes_null_cover_image_url_when_no_cover(): void
    {
        // When the track has no cover image,
        // the waveform's `coverImageUrl` is
        // null and the factory uses the default
        // zinc / rose colors (no color
        // extraction is attempted).
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => null,
        ]);

        $html = Livewire::test(TracksShow::class, ['track' => $track])
            ->html();

        $this->assertStringContainsString('coverImageUrl: null', $html);
    }

    public function test_track_page_passes_show_cursor_and_waveform_height(): void
    {
        // The track-page hero passes
        // `showCursor: true` (the 1 px
        // vertical playhead line) and a
        // larger `waveformHeight` so the
        // bars read as a hero on desktop.
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
        ]);

        $html = Livewire::test(TracksShow::class, ['track' => $track])
            ->html();

        $this->assertStringContainsString('showCursor: true', $html);
        $this->assertStringContainsString('waveformHeight: 128', $html);
    }

    public function test_track_page_renders_time_display(): void
    {
        // The track-page hero shows the
        // elapsed time (from the global
        // player's `playerPosition` store)
        // and the total time (the track's
        // duration in m:ss format) to the
        // right of the waveform.
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'duration_ms' => 312000, // 5:12
        ]);

        $html = Livewire::test(TracksShow::class, ['track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="track-page-time-display"', $html);
        $this->assertStringContainsString('data-test="track-page-elapsed-time"', $html);
        $this->assertStringContainsString('data-test="track-page-total-time"', $html);
        $this->assertStringContainsString('5:12', $html);
    }
}
