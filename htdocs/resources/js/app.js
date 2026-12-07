import WaveSurfer from 'wavesurfer.js';
import { registerPlayerStore } from './player/player-store.js';
import { registerGlobalPlayer } from './player/global-player.js';
import { registerCommentComposer } from './player/comment-composer.js';
import { registerCardWaveform } from './player/card-waveform.js';
import { registerImageCropper } from './player/image-cropper.js';
import { registerArticleGallery } from './player/article-gallery.js';
import { registerCommunityTrackCard } from './player/community-track-card.js';
import { registerHeroBannerStore } from './hero-banner.js';
import { registerAuthRequiredListener } from './auth-required.js';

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

// Copy a text to the clipboard and TELL THE USER about it.
//
// The write has to happen in the browser (only the browser can
// touch the clipboard), so the confirmation is client side too:
// the helper dispatches an `app:copied` window event and the
// toast component (`resources/views/components/copy-toast.blade.php`,
// mounted in the layouts) shows the message.
//
// The fallback is the old `document.execCommand('copy')` trick, for
// browsers without the async clipboard API (or in a non-secure
// context). The event carries whether the copy actually worked, so
// the toast can tell the user to copy the text by hand when it did
// not.
window.copyToClipboard = async (text, message) => {
    let ok = false;

    try {
        await navigator.clipboard.writeText(text);
        ok = true;
    } catch (e) {
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.position = 'absolute';
        field.style.left = '-9999px';
        document.body.appendChild(field);
        field.select();

        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }

        document.body.removeChild(field);
    }

    window.dispatchEvent(new CustomEvent('app:copied', {
        detail: { ok, message: message || null },
    }));

    return ok;
};

// A guest who clicks a control that needs an account (the heart on
// a track card, the repost button, the follow button) gets the
// "sign in to continue" modal instead of a silent no-op. ONE
// delegated listener handles every such control -- see
// resources/js/auth-required.js.
registerAuthRequiredListener();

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

        // The front page's hero banner: the banner itself and the
        // header button that brings it back live in different
        // Alpine scopes, so the state travels through this store.
        registerHeroBannerStore(window.Alpine);
    }
});
