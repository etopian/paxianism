import WaveSurfer from 'wavesurfer.js';
import { registerPlayerStore } from './player/player-store.js';
import { registerGlobalPlayer } from './player/global-player.js';
import { registerCommentComposer } from './player/comment-composer.js';
import { registerCardWaveform } from './player/card-waveform.js';
import { registerImageCropper } from './player/image-cropper.js';
import { registerArticleGallery } from './player/article-gallery.js';
import { registerCommunityTrackCard } from './player/community-track-card.js';

// Cropt is the image cropper used by the
// profile edit modal. The library ships its
// own stylesheet at `cropt/src/cropt.css` --
// Vite picks up the CSS import and bundles it
// into the main app.css so the cropper
// styles load with the rest of the page
// (no FOUC). Importing it here means the
// resource is a single asset, not a separate
// <link> in the layout.
import 'cropt/src/cropt.css';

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
        registerCommentComposer(window.Alpine);
        registerCardWaveform(window.Alpine);
        registerImageCropper(window.Alpine);
        registerArticleGallery();
        registerCommunityTrackCard(window.Alpine);
    }
});
