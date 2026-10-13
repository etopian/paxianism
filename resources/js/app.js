import WaveSurfer from 'wavesurfer.js';
import { registerPlayerStore } from './player/player-store.js';
import { registerGlobalPlayer } from './player/global-player.js';
import { registerTrackPagePlayer } from './player/track-page-player.js';
import { registerCommentComposer } from './player/comment-composer.js';
import { registerCardWaveform } from './player/card-waveform.js';

// Expose WaveSurfer globally so the Alpine data components in
// resources/views/livewire/player/global-player.blade.php and
// resources/views/livewire/tracks/show.blade.php can use it without
// having to import the module from a Blade stack.
window.WaveSurfer = WaveSurfer;

// Register Alpine data factories. We hook into `alpine:init` (fired
// by Alpine just before Alpine.start()) so the data is available
// the moment Flux mounts our root components. Doing this from
// app.js (a Vite-bundled module in <head>) is reliable; a Blade
// @push('head') inline script would race against Alpine.start()
// and the head partial doesn't render @stack('head') anyway.
document.addEventListener('alpine:init', () => {
    if (window.Alpine) {
        // Order matters: the player store must exist before the
        // global / inline player factories start writing to it
        // on `timeupdate`.
        registerPlayerStore(window.Alpine);
        registerGlobalPlayer(window.Alpine);
        registerTrackPagePlayer(window.Alpine);
        registerCommentComposer(window.Alpine);
        registerCardWaveform(window.Alpine);
    }
});
