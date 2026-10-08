<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GlobalPlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_audio_url_resolves_to_the_stream_endpoint(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $component = new GlobalPlayer;
        $url = $component->audioUrl($track->id);

        $this->assertSame(route('audio.stream', ['track' => $track->slug]), $url);
    }

    public function test_audio_url_returns_null_for_missing_track(): void
    {
        $component = new GlobalPlayer;

        $this->assertNull($component->audioUrl(99_999));
    }

    public function test_peaks_url_resolves_to_the_public_storage_url(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'waveform_path' => 'tracks/'.$user->id.'/peaks.json',
        ]);

        $component = new GlobalPlayer;
        $url = $component->peaksUrl($track->id);

        $this->assertSame(Storage::disk('public')->url($track->waveform_path), $url);
    }

    public function test_peaks_url_returns_null_when_no_waveform(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'waveform_path' => null,
        ]);

        $component = new GlobalPlayer;

        $this->assertNull($component->peaksUrl($track->id));
    }

    public function test_track_summary_returns_shape_alpine_can_consume(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create([
            'duration_ms' => 1234,
        ]);

        $component = new GlobalPlayer;
        $summary = $component->trackSummary($track->id);

        $this->assertSame($track->id, $summary['id']);
        $this->assertSame($track->slug, $summary['slug']);
        $this->assertSame($track->title, $summary['title']);
        $this->assertSame($user->name, $summary['artist']);
        $this->assertSame(1234, $summary['duration_ms']);
    }

    public function test_track_summary_returns_null_for_missing_track(): void
    {
        $component = new GlobalPlayer;

        $this->assertNull($component->trackSummary(99_999));
    }
}
