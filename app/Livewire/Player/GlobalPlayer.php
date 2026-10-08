<?php

declare(strict_types=1);

namespace App\Livewire\Player;

use App\Livewire\Actions\RecordListen;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

/**
 * Persistent audio player shown at the bottom of every page that uses
 * the `layouts.app` layout.
 *
 * The actual WaveSurfer.js instance is created and torn down by Alpine
 * on the client; this component is just the data layer — it provides
 * the URLs (audio stream + waveform peaks) and a single Livewire
 * action (`loadTrack`) that a page can dispatch to start playback.
 *
 * Playback state (currentTrackId, position) lives in localStorage so
 * the audio survives page navigation without a server roundtrip.
 */
class GlobalPlayer extends Component
{
    /**
     * Public URL of the audio stream endpoint for the given track.
     * Kept as a Livewire method (not a computed property) so it can be
     * invoked directly from Alpine: `$wire.call('audioUrl', trackId)`.
     */
    public function audioUrl(int $trackId): ?string
    {
        $track = Track::find($trackId);

        if ($track === null) {
            return null;
        }

        return route('audio.stream', ['track' => $track->slug]);
    }

    /**
     * Public URL of the waveform peaks JSON for the given track.
     * Same invocation pattern as audioUrl.
     */
    public function peaksUrl(int $trackId): ?string
    {
        $track = Track::find($trackId);

        if ($track === null || $track->waveform_path === null) {
            return null;
        }

        return Storage::disk('public')->url($track->waveform_path);
    }

    /**
     * Lightweight track summary Alpine reads on load (id, slug, title,
     * artist name, duration_ms). Returns null if the track is gone.
     *
     * @return array{id:int,slug:string,title:string,artist:string,duration_ms:?int}|null
     */
    public function trackSummary(int $trackId): ?array
    {
        $track = Track::with('user:id,name,username')->find($trackId);

        if ($track === null) {
            return null;
        }

        return [
            'id' => $track->id,
            'slug' => $track->slug,
            'title' => $track->title,
            'artist' => $track->user->name,
            'duration_ms' => $track->duration_ms,
        ];
    }

    /**
     * Record a listen for the current track. Called by the Alpine
     * globalPlayer once the position crosses the dedupe threshold
     * (30 s). Returns silently for guests with no track; the
     * RecordListen action handles dedupe.
     */
    public function recordPlay(int $trackId): void
    {
        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        (new RecordListen)->record($track, request());
    }

    public function render(): View
    {
        return view('livewire.player.global-player');
    }
}
