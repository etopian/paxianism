// The navigate-away guard.
//
// ONE site-wide pair of listeners warns the visitor before they
// leave a page that still holds in-progress work:
//
//   - `beforeunload` (window) -- a REAL unload: the tab is closed,
//     refreshed, or the visitor follows a link that navigates the
//     document itself (a plain external link, a non-wire:navigate
//     form post). The browser shows its own GENERIC dialog here --
//     the text cannot be customised (an anti-scam measure), which
//     is why no message is passed: `preventDefault()` plus the
//     legacy `returnValue` are the only two signals, and BOTH are
//     needed (Chrome/Edge ignore preventDefault alone).
//
//   - `livewire:navigate` (document) -- the IN-APP navigation
//     (wire:navigate) does NOT unload the document, so
//     `beforeunload` never fires for it. Livewire fires this
//     CANCELABLE event before it starts; calling
//     `preventDefault()` aborts the swap. Here we CAN ask: a
//     `confirm()` runs first, and only a declined confirm cancels
//     the navigation -- the dialog is the feedback a silently
//     swallowed click would lack.
//
// Why two token sets? WORK DIFFERS IN WHAT IT LOSES:
//
//   - PLAYBACK survives in-app navigation: the global player is
//     `@persist`-ed and the music keeps playing across pages, so
//     warning on every in-app link click while a track plays would
//     be maddening. A playback token is checked on real unloads
//     ONLY.
//
//   - An UPLOAD dies with the page: a wire:navigate swaps the body,
//     the Livewire component (and its in-flight `$wire.upload` /
//     `wire:model` file upload) is torn down mid-flight. An upload
//     token is checked on real unloads AND on wire:navigate.
//
// The features register their work with two exported pairs:
//
//   markUnsavedOnUnload(token) / clearUnsavedOnUnload(token)
//     -- real unloads only (playback).
//
//   markUnsavedOnNavigate(token) / clearUnsavedOnNavigate(token)
//     -- real unloads AND in-app navigation (uploads).
//
// Tokens are plain strings, deduped in a Set: two concurrent
// uploads use two distinct tokens, so finishing one never lifts
// the other's guard.
//
// The `wire:model` file uploads need NO per-feature wiring: the
// core listens for Livewire's element events
// (`livewire-upload-start` / `-finish` / `-error` / `-cancel`,
// which bubble to the window from every `wire:model` file input --
// the replace-audio modal, the avatar field, ...) and tracks each
// upload under its own `componentId:property` token. Only the
// MANUAL `$wire.upload()` calls bypass those events (the upload
// form and the image cropper) -- those two modules mark and clear
// their own tokens.

const unloadOnly = new Set();

const unloadAndNavigate = new Set();

export function markUnsavedOnUnload(token) {
    unloadOnly.add(token);
}

export function clearUnsavedOnUnload(token) {
    unloadOnly.delete(token);
}

export function markUnsavedOnNavigate(token) {
    unloadAndNavigate.add(token);
}

export function clearUnsavedOnNavigate(token) {
    unloadAndNavigate.delete(token);
}

export function hasUnsavedNavigation() {
    return unloadOnly.size > 0 || unloadAndNavigate.size > 0;
}

// The confirm() text for the IN-APP navigation. Translated by the
// server and carried in a meta tag the head partial renders --
// a module cannot call Blade's __().
function leaveMessage() {
    const meta = document.querySelector('meta[name="unsaved-navigation"]');

    return meta && meta.content
        ? meta.content
        : 'An upload is still in progress. Leaving this page will lose it. Leave anyway?';
}

function guardUnload(event) {
    if (unloadOnly.size === 0 && unloadAndNavigate.size === 0) {
        return;
    }

    event.preventDefault();
    // Legacy Chrome/Edge: without a returnValue the dialog does
    // not appear at all. The value's TEXT is never shown.
    event.returnValue = '';
}

function guardWireNavigate(event) {
    if (unloadAndNavigate.size === 0) {
        return;
    }

    if (window.confirm(leaveMessage())) {
        return;
    }

    event.preventDefault();
}

function trackLivewireUploadStart(event) {
    const detail = event && event.detail ? event.detail : {};

    if (! detail.id || ! detail.property) {
        return;
    }

    markUnsavedOnNavigate(detail.id + ':' + detail.property);
}

function trackLivewireUploadEnd(event) {
    const detail = event && event.detail ? event.detail : {};

    if (! detail.id || ! detail.property) {
        return;
    }

    clearUnsavedOnNavigate(detail.id + ':' + detail.property);
}

export function installNavigateAwayGuard() {
    // Idempotent: app.js is loaded once per document, but a future
    // test or double import must not stack a second pair of
    // listeners.
    if (window.__paxianismNavigateAwayInstalled) {
        return;
    }
    window.__paxianismNavigateAwayInstalled = true;

    window.addEventListener('beforeunload', guardUnload);

    // Livewire's PRE-navigation hook. `livewire:navigate` is the
    // cancelable one Livewire forwards from Alpine's navigate
    // event (the vendor forwards `alpine:navigate` and propagates
    // defaultPrevented back -- preventing it aborts the swap).
    document.addEventListener('livewire:navigate', guardWireNavigate);

    // EVERY `wire:model` file upload on the site (they bubble to
    // the window; see the module head comment).
    window.addEventListener('livewire-upload-start', trackLivewireUploadStart);
    window.addEventListener('livewire-upload-finish', trackLivewireUploadEnd);
    window.addEventListener('livewire-upload-error', trackLivewireUploadEnd);
    window.addEventListener('livewire-upload-cancel', trackLivewireUploadEnd);
}
