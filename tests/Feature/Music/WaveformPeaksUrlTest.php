<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The waveform peaks live on the PRIVATE `tracks` disk, so the only
 * way the browser can get them is the streamed route
 * (`audio.peaks`). The cards used to build a public-disk URL
 * (`/storage/audio/{id}/peaks.json`) and every waveform 404ed.
 */
class WaveformPeaksUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_track_points_its_peaks_at_the_streamed_route(): void
    {
        $track = Track::factory()->create();

        $this->assertSame('/audio/'.$track->slug.'/peaks', $track->peaksUrl());
    }

    public function test_a_track_without_a_waveform_has_no_peaks_url(): void
    {
        $this->assertNull(Track::factory()->processing()->create()->peaksUrl());
    }

    public function test_the_cards_never_point_at_the_public_disk(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        // Signed in: the front page shows the latest public tracks.
        $html = $this->actingAs($user)->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('/peaks', $html);
        $this->assertStringNotContainsString('/storage/audio/', $html);
        $this->assertStringNotContainsString('peaks.json', $html);
    }
}
