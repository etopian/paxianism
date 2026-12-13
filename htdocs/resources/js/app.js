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
import { registerAppearanceToggle } from './appearance-toggle.js';
import { registerCopyToast } from './copy-toast.js';
import { initBroadcasting } from './broadcast/echo.js';
import { initTrackProcessingListener } from './broadcast/track-processing.js';
import { initUserEventsListener } from './broadcast/user-events.js';
import { registerPasskeyRegistration } from './passkey-registration.js';
import { registerPasskeyVerify } from './passkey-verify.js';
import { registerTrackCard } from './track-card.js';
import { registerPlaylistEditor } from './playlist-editor.js';
import { registerPlaylistPicker } from './playlist-picker.js';
import { registerTwoFactor } from './two-factor.js';
import { registerArticleEditor } from './article-editor.js';
import { registerServiceEditor } from './service-editor.js';
import { registerCropperPreview } from './cropper-preview.js';
import { registerTrackEditForm } from './track-cover-upload.js';
import { registerStreamHero } from './stream-hero.js';
import { registerShareModal } from './share-modal.js';
import { registerShareDropdown } from './share-dropdown.js';
import { registerRelatedTracks } from './related-tracks.js';
import { registerPromotedTracks } from './promoted-tracks.js';
import { registerTrendingAlbums } from './trending-albums.js';
import { registerFluxCarousel } from './carousel.js';
import { registerMessages } from './messages.js';
import { registerModals } from './modals.js';
import { registerCoverTint } from './cover-tint.js';
import { registerTrackUploadForm } from './track-upload-form.js';
import { registerTurnstileGate } from './turnstile-gate.js';
import { installNavigateAwayGuard } from './navigate-away.js';
// The cover LIGHTBOX: `alpine-tailwind-lightbox`
// (https://github.com/oli-laban/alpine-tailwind-lightbox, MIT)
// with the focus plugin it needs for the focus trap.
//
// Both are registered on `alpine:init`, which fires right before
// Alpine walks the DOM -- late enough for `window.Alpine` to
// exist, early enough for the plugin's `x-lightbox` directive to
// be picked up by the walk.
//
// The plugin's OWN template is not used: it is replaced by our own
// markup (see `resources/views/components/lightbox.blade.php`),
// because its expressions cannot be read by the CSP-safe build of
// Alpine.
import focus from '@alpinejs/focus';
import lightbox from 'alpine-tailwind-lightbox';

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

// A "Copy link" button.
//
// The helper above lives on `window`, and the CSP-safe build of
// Alpine cannot CALL a global from an attribute: its expression
// language has no browser globals (an identifier is resolved
// against the Alpine scope, which holds the data stack and the
// magics), so `x-on:click="copyToClipboard(...)"` fails at runtime
// with "Undefined variable: copyToClipboard" and the button
// silently does nothing.
//
// So the buttons carry the text in a `data-copy-text` attribute
// (and the message in `data-copy-message`), and this ONE delegated
// listener does the copy. A button that copies a LIVE value (the
// permalink of a playlist that is not saved yet) points at the
// field with `data-copy-from` instead -- the selector of the
// input the text is read from.
//
// The listener runs in the CAPTURE phase on purpose: a button
// inside a row carries `@click.stop` (the row's other actions
// stop the click there), and a listener on the bubble phase would
// never see the click.
document.addEventListener('click', (event) => {
    const trigger = event.target instanceof Element
        ? event.target.closest('[data-copy-text], [data-copy-from]')
        : null;

    if (! trigger) {
        return;
    }

    event.preventDefault();

    const source = trigger.getAttribute('data-copy-from');
    const text = source
        ? (document.querySelector(source)?.value ?? '')
        : (trigger.getAttribute('data-copy-text') ?? '');

    window.copyToClipboard(
        text,
        trigger.getAttribute('data-copy-message') ?? '',
    );
}, true);

// Dispatch a window event.
//
// The CSP-safe build of Alpine -- the one Livewire ships when
// `livewire.csp_safe` is on -- reads its expressions with a small
// parser, and `new` is not part of that language. An inline
// `window.dispatchEvent(new CustomEvent('x', { detail: ... }))`
// in an attribute is therefore a parse error there, and the
// control it drives silently stops working.
//
// This helper is the way to fire an event from an attribute:
//
//   x-on:click="window.dispatchAppEvent('track-selected', { id: 12 })"
//
window.dispatchAppEvent = (name, detail = null) => {
    window.dispatchEvent(new CustomEvent(name, { detail }));
};

// The initials of a name ("Ada Lovelace" -> "AL").
//
// The same reason as `dispatchAppEvent`: the expression language of
// the CSP-safe Alpine build has no arrow functions, so
// `name.split(' ').map(p => p[0])` cannot be written in an
// attribute.
window.initials = (name) => {
    const parts = String(name ?? '')
        .trim()
        .split(/\s+/)
        .filter((part) => part !== '');

    if (parts.length === 0) {
        return '';
    }

    return parts
        .slice(0, 2)
        .map((part) => part.charAt(0))
        .join('')
        .toUpperCase();
};

// A guest who clicks a control that needs an account (the heart on
// a track card, the repost button, the follow button) gets the
// "sign in to continue" modal instead of a silent no-op. ONE
// delegated listener handles every such control -- see
// resources/js/auth-required.js.
registerAuthRequiredListener();

// The navigate-away guard: ONE site-wide pair of listeners warns
// the visitor before they close / refresh the tab while music
// plays, or before they navigate away while an upload is still in
// flight -- see resources/js/navigate-away.js. Installed EARLY so
// the `livewire:navigate` listener exists before the visitor can
// click a wire:navigate link.
installNavigateAwayGuard();

// Broadcasting (Laravel Reverb): opens the WebSocket only when the
// server injected a BroadcastConfig (signed-in + reverb connection --
// see resources/js/broadcast/echo.js), then subscribes the track
// page's processing listener when the page carries its marker and
// the account's own channel (the header's bell and the messages
// icon).
initBroadcasting();
initTrackProcessingListener();
initUserEventsListener();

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
        // The lightbox plugin registers the `lightbox` store, the
        // `$lightbox` magic and the `x-lightbox` directive; the
        // focus plugin registers the `x-trap` directive the
        // lightbox's template uses.
        window.Alpine.plugin(focus);
        window.Alpine.plugin(lightbox);

        // The store gets ONE helper of our own: the POSITION of
        // the image on screen ("2 / 5"). The plugin's own template
        // used a template literal for it, which the CSP-safe build
        // of Alpine cannot read.
        const lightboxStore = window.Alpine.store('lightbox');

        // The group is created HERE, not when the first trigger is
        // initialised: the template reads `items[group].length`
        // before anybody opened a lightbox, and a missing group is
        // a null the Alpine scope would trip over.
        lightboxStore.items.covers = lightboxStore.items.covers || [];
        lightboxStore.show.covers = lightboxStore.show.covers || null;

        lightboxStore.position = function (group) {
            const items = this.items[group] || [];
            const current = this.show[group];
            const index = items.findIndex((item) => current && item.id === current.id);

            return index + 1;
        };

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

        // The scopes that used to be inline `x-data` objects.
        // They live in modules because the CSP-safe build of
        // Alpine cannot parse a function body in an attribute.
        registerAppearanceToggle(window.Alpine);
        registerCopyToast(window.Alpine);
        registerPasskeyRegistration(window.Alpine);
        registerPasskeyVerify(window.Alpine);
        registerTrackCard(window.Alpine);
        registerPlaylistEditor(window.Alpine);
        registerPlaylistPicker(window.Alpine);
        registerTwoFactor(window.Alpine);
        registerArticleEditor(window.Alpine);
        registerServiceEditor(window.Alpine);
        registerCropperPreview(window.Alpine);
        registerTrackEditForm(window.Alpine);
        registerStreamHero(window.Alpine);
        registerShareModal(window.Alpine);
        registerShareDropdown(window.Alpine);
        registerRelatedTracks(window.Alpine);
        registerPromotedTracks(window.Alpine);
        registerTrendingAlbums(window.Alpine);
        registerFluxCarousel(window.Alpine);
        registerMessages(window.Alpine);
        registerModals(window.Alpine);
        registerCoverTint(window.Alpine);
        registerTrackUploadForm(window.Alpine);

        // The Turnstile gate of the global player (docs/TURNSTILE.md):
        // the widget a guest solves before the server mints their
        // first audio URL. Lives in a module -- the CSP-safe build
        // cannot read the explicit-render calls it makes.
        registerTurnstileGate(window.Alpine);
    }
});
