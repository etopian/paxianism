// The Alpine scopes of the SoundCloud track card.
//
// They live in a bundled module (and not in inline `x-data`
// objects) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body. An inline object with methods is a parse error
// there and the control silently stops working.
//
// Two scopes live here:
//
//   - `trackCardMenu`     -- the kebab ("more") menu of a card;
//   - `trackCardComment`  -- the inline comment form of a card.

export function registerTrackCard(Alpine) {
    // The kebab menu of a track card.
    //
    // The menu is Alpine-local (no Livewire round trip per click):
    // every card has its own dropdown because the state belongs to
    // the card's own scope, not to a shared Livewire property.
    //
    // It is closed by:
    //   1. clicking the kebab again (toggle);
    //   2. pressing Escape (the window listener);
    //   3. clicking outside the menu (the window listener below,
    //      which excludes the trigger and the panel -- Alpine's own
    //      `x-on:click.outside` fires on the trigger too, which
    //      would re-open the menu in a flicker loop).
    Alpine.data('trackCardMenu', (config = {}) => ({
        moreOpen: false,

        // The track the menu belongs to. The values are handed over
        // by the server so the "Post to community" dispatch can
        // carry them without another round trip.
        trackId: config.trackId ?? null,
        trackTitle: config.trackTitle ?? '',
        trackUploaderSlug: config.trackUploaderSlug ?? '',
        trackCoverPath: config.trackCoverPath ?? null,

        toggleMore() {
            this.moreOpen = ! this.moreOpen;
        },

        closeMore() {
            this.moreOpen = false;
        },

        // The window listener that closes the menu when the click
        // landed outside of it.
        onOutsideClick(event) {
            const target = event.target;

            if (! target || typeof target.closest !== 'function') {
                this.closeMore();
                return;
            }

            if (target.closest('[data-track-card-more-panel]')
                || target.closest('[data-track-card-more-trigger]')) {
                return;
            }

            this.closeMore();
        },

        // Open the "post to community" modal.
        //
        // The menu is closed BEFORE the dispatch, so the dropdown
        // disappears first and the modal animation runs on top of
        // the clean page.
        postToCommunity() {
            this.closeMore();

            window.dispatchEvent(new CustomEvent('post-track-to-community', {
                detail: {
                    trackId: this.trackId,
                    trackTitle: this.trackTitle,
                    trackUploaderSlug: this.trackUploaderSlug,
                    trackCoverPath: this.trackCoverPath,
                },
            }));
        },

        // Open the "add to playlist" modal.
        //
        // The modal is a top-level Livewire component (mounted in
        // the layout), so it is reached through a window event --
        // the card itself does not know anything about it.
        //
        // The menu is closed BEFORE the dispatch, for the same
        // reason as `postToCommunity()` above.
        addToPlaylist() {
            this.closeMore();

            window.dispatchEvent(new CustomEvent('show-track-playlist', {
                detail: {
                    id: this.trackId,
                },
            }));
        },

        // Open the "add as related track" modal.
        //
        // The modal is a top-level Livewire component (mounted in
        // the layout), so it is reached through a window event --
        // the card itself does not know anything about it.
        //
        // The menu is closed BEFORE the dispatch, for the same
        // reason as `addToPlaylist()` above.
        addAsRelatedTrack() {
            this.closeMore();

            window.dispatchEvent(new CustomEvent('show-track-related', {
                detail: {
                    id: this.trackId,
                },
            }));
        },

        // Ask for the track's DOWNLOAD.
        //
        // Click-minted (docs/TURNSTILE.md): the card no longer
        // renders the signed URL -- a scraper could harvest every
        // card's href straight out of the feed HTML. The dispatch
        // is heard by the global player (mounted once per page),
        // which mints the URL through `GlobalPlayer::mintDownload()`
        // -- and, for an unverified guest, asks for the human
        // check first.
        //
        // The menu is closed BEFORE the dispatch, for the same
        // reason as `addToPlaylist()` above.
        downloadTrack() {
            this.closeMore();

            window.dispatchEvent(new CustomEvent('track-download-request', {
                detail: {
                    id: this.trackId,
                },
            }));
        },
    }));

    // The inline comment form of a track card.
    //
    // The state is intentionally Alpine-local (and NOT
    // `wire:model.live.debounce.150ms` like the track-page
    // composer):
    //   1. each card's input is independent -- a single Livewire
    //      `newCommentBody` property would be shared across all
    //      the cards on the page;
    //   2. no network round trip on every keystroke (a profile page
    //      can render dozens of cards);
    //   3. the card's WaveSurfer instance is peaks-only and the
    //      global player is the audio source, so there is no
    //      Livewire-driven re-render of the card body that would
    //      clobber the textarea mid-typing.
    Alpine.data('trackCardComment', (config = {}) => ({
        trackId: config.trackId ?? null,
        body: '',
        submitting: false,
        error: '',

        async submit() {
            if (! this.body.trim()) {
                return;
            }

            this.submitting = true;
            this.error = '';

            try {
                await this.$wire.postCommentFromCard(this.trackId, this.body);
                this.body = '';
            } catch (e) {
                this.error = (e && e.message)
                    ? e.message
                    : 'Could not post comment.';
            } finally {
                this.submitting = false;
            }
        },
    }));
}
