// The live "your track finished processing" listener.
//
// When `ProcessTrackAudio` succeeds it broadcasts `TrackProcessed` on
// the track's PRIVATE channel (`track.{id}`, gated by
// `TrackPolicy::broadcast` -- the persona's managers only). The
// artist is usually sitting on the track page the upload redirected
// them to, which still shows the "still processing" notice; this
// listener lets that page re-render with the waveform the moment it
// exists.
//
// The subscription is made HERE, by hand, and NOT with Livewire's
// `#[On('echo-private:...')]` attribute: Livewire parses every echo
// listener it finds on a component at init time and warns
// "Laravel Echo cannot be found" on the console when `window.Echo`
// does not exist -- and the track page renders for GUESTS too (the
// marker is manager-only), so the warning would light
// up the console on every guest visit and fail the browser smoke
// tests. This module only subscribes when BOTH are true: the server
// injected a BroadcastConfig (signed-in + `BROADCAST_CONNECTION=reverb`)
// AND the page carries the manager-only `[data-broadcast-track]`
// marker. A guest never opens a socket at all.
//
// The marker is rendered on EVERY track page the managers can see --
// not only while the track is unprocessed. The "replace the audio"
// flow sends a finished track back into the processing state (the
// waveform belongs to the OLD file), and the page has to hear the
// job's `TrackProcessed` to swap in the new waveform; without the
// marker the replacement left the page showing the old duration and
// the old waveform until a manual reload.
//
// The event itself travels to the view as a plain window event
// (`track-processed`); the processing notice AND the marker listen
// with Alpine (`x-on:track-processed.window="$wire.$refresh()"`), which is
// CSP-parseable and needs no Livewire echo machinery.

let subscribedChannel = null;

function leaveSubscribedChannel() {
    if (window.Echo && subscribedChannel) {
        window.Echo.leave(subscribedChannel);
        subscribedChannel = null;
    }
}

function subscribeToProcessingTrack() {
    // A wire:navigate swap means a new page: drop the previous
    // subscription first (leave() is a no-op when nothing is
    // subscribed).
    leaveSubscribedChannel();

    if (! window.Echo) {
        return;
    }

    const marker = document.querySelector('[data-broadcast-track]');
    if (! marker) {
        return;
    }

    const trackId = marker.dataset.broadcastTrack;
    if (! trackId) {
        return;
    }

    subscribedChannel = `track.${trackId}`;

    window.Echo
        .private(subscribedChannel)
        .listen('TrackProcessed', (event) => {
            window.dispatchEvent(new CustomEvent('track-processed', {
                detail: event ?? {},
            }));
        });
}

export function initTrackProcessingListener() {
    subscribeToProcessingTrack();

    // Every wire:navigate page change re-reads the marker (the
    // marker lives on the track page, for the persona's managers).
    window.addEventListener('livewire:navigated', subscribeToProcessingTrack);
}
