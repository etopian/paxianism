// The scopes of the two layout-level modals that are opened by a
// WINDOW event: the "sign in to continue" modal (for a guest) and
// the lyrics modal.
//
// They live in a bundled module (and not in inline `x-data`
// objects) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body (and cannot evaluate the `?.` / `??` operators either).
//
// Both modals are opened by a plain window event (NOT by a Livewire
// `#[On]` handler): Livewire v4 only catches events that carry
// Livewire's own marker, so a
// `window.dispatchEvent(new CustomEvent('auth-required'))` would
// never reach an `#[On]` handler.

export function registerModals(Alpine) {
    // The "sign in to continue" modal.
    //
    // A guest who clicks a control that needs an account (the heart
    // on a track card, the repost button, the follow button) gets
    // this modal instead of a button that silently does nothing.
    Alpine.data('authModal', () => ({
        // The reason picks the headline of the modal ("Sign in to
        // like this track.", ...).
        showFromEvent(event) {
            const detail = event && event.detail ? event.detail : {};

            this.$wire.show(detail.reason ?? '');
        },
    }));

    // The lyrics modal.
    //
    // It has two modes: the viewer (the lyrics of a track) and the
    // COMPOSE mode (the upload form has no track yet, so it asks
    // for the lyrics before the track exists).
    Alpine.data('lyricsModal', () => ({
        // The compose event carries the lyrics the user already
        // pasted into the upload form.
        openComposerFromEvent(event) {
            const detail = event && event.detail ? event.detail : {};

            this.$wire.openComposer(detail.lyrics ?? '');
        },
    }));
}
