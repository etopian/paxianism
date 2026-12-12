// The track list of the playlist / album editor modal.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body.
//
// The list is an Alpine array: the server hands over the tracks it
// holds (`tracks`) and their order (`order`), the user re-orders
// them by drag & drop, and the whole new order travels back to the
// server in one go.

export function registerPlaylistEditor(Alpine) {
    // The playlist page's "Add to play queue" button.
    //
    // The button dispatches a window event (the global player's
    // Alpine layer does the server call -- the same pattern the
    // track cards use) and lights up for a moment.
    Alpine.data('playlistQueueButton', (config = {}) => ({
        // The ids of the tracks the playlist holds.
        //
        // The payload travels as a JSON STRING (`idsJson`): the
        // expression language of the CSP-safe Alpine build has no
        // `JSON` global, so an array in an attribute would be
        // decoded by a `JSON.parse(...)` call that the parser
        // cannot evaluate -- and the whole scope would die with
        // "Undefined variable: JSON". The string is decoded here.
        ids: config.ids ?? parseJson(config.idsJson) ?? [],
        // True while the button shows "Added".
        added: false,
        // Whether the "replace the queue?" confirmation is open.
        askReplace: false,

        // The FIRST click: ask what to do with the current
        // queue. (A playlist with no tracks never reaches this
        // point -- the button is not rendered for one.)
        queue() {
            if (this.ids.length === 0) return;

            this.askReplace = true;
        },

        // "No" -- keep the queue, append the playlist at the END.
        // The answer also closes the dialog and lights the button
        // up, exactly like the append-only behaviour used to.
        append() {
            this.askReplace = false;

            window.dispatchAppEvent('playlist-queued', { ids: this.ids });

            this.added = true;

            setTimeout(() => {
                this.added = false;
            }, 2500);
        },

        // "Yes" -- throw the current queue away, put the
        // playlist's tracks in its place and start playing the
        // first one. The server (`playTracksAsQueue`) does the
        // swap and dispatches `track-selected`.
        replace() {
            this.askReplace = false;

            window.dispatchAppEvent('playlist-queue-replace', { ids: this.ids });

            this.added = true;

            setTimeout(() => {
                this.added = false;
            }, 2500);
        },
    }));

    Alpine.data('playlistEditorTracks', (config = {}) => ({
        // The ids of the tracks in the playlist, in their order.
        //
        // The payload travels as a JSON STRING (`orderJson`): the
        // expression language of the CSP-safe Alpine build has no
        // `JSON` global, so an array in an attribute would be
        // decoded by a `JSON.parse(...)` call that the parser
        // cannot evaluate. The string is decoded here.
        order: config.order ?? parseJson(config.orderJson) ?? [],
        // The tracks themselves (the server renders the rows).
        tracks: config.tracks ?? parseJson(config.tracksJson) ?? [],
        // The id of the row that is being dragged.
        dragging: null,
        // True when the order changed and was not saved yet.
        dirty: false,
        // The permalink base ("/u/<username>/playlist") -- the
        // preview slug is built from it in the browser.
        permalinkBase: config.permalinkBase ?? '',

        // Drop the dragged row onto another one.
        drop(targetId) {
            if (! this.dragging || this.dragging === targetId) {
                this.dragging = null;
                return;
            }

            const from = this.order.indexOf(this.dragging);
            const to = this.order.indexOf(targetId);

            if (from === -1 || to === -1) {
                this.dragging = null;
                return;
            }

            this.order.splice(from, 1);
            this.order.splice(to, 0, this.dragging);
            this.dragging = null;
            this.dirty = true;
        },

        // The track behind an id (null when it is gone).
        track(id) {
            return this.tracks.find((t) => t.id === id) ?? null;
        },

        // The same, but as a plain value for the template -- the
        // optional chaining (`track(id)?.title`) is not part of the
        // expression language of the CSP-safe Alpine build.
        trackTitle(id) {
            return this.track(id)?.title ?? '';
        },

        trackArtist(id) {
            return this.track(id)?.artist ?? '';
        },

        trackArtwork(id) {
            return this.track(id)?.artwork ?? '';
        },

        trackDuration(id) {
            return this.track(id)?.duration ?? 0;
        },

        // The slug of a title: lowercase, dashes, no accents.
        slug(value) {
            return String(value ?? '')
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9\s-]/g, '')
                .replace(/[\s-]+/g, '-')
                .replace(/^-+|-+$/g, '') || 'playlist';
        },

        // The permalink of a playlist that is not saved yet: it is
        // built in the browser, so it follows the typing without a
        // round trip to the server.
        previewPermalink() {
            return this.permalinkBase + '/' + this.slug(this.$wire.playlistTitle);
        },

        // A duration in milliseconds as `m:ss`.
        durationLabel(milliseconds) {
            if (! milliseconds) {
                return '';
            }

            const seconds = Math.floor(milliseconds / 1000);
            const minutes = Math.floor(seconds / 60);

            return minutes + ':' + String(seconds % 60).padStart(2, '0');
        },

        // Remove a track from the playlist.
        async remove(id) {
            await this.$wire.removeTrack(id);

            this.order = this.order.filter((trackId) => trackId !== id);
            this.tracks = this.tracks.filter((t) => t.id !== id);
            this.dirty = true;
        },

        // The server saved the order -- adopt it.
        applyOrder(order) {
            this.order = order;
            this.dirty = false;
        },

        // A track was added through the picker.
        //
        // The check keeps it idempotent: a re-render may have
        // re-seeded the list from the server already (the track is
        // in the playlist by then).
        addTrack(track) {
            if (! track) {
                return;
            }

            if (! this.order.includes(track.id)) {
                this.order.push(track.id);
                this.tracks.push(track);
            }
        },
    }));
}

/**
 * Decode a JSON string that came from an Alpine attribute.
 *
 * The CSP-safe build of Alpine has no `JSON` in its expression
 * language, so a payload cannot be decoded in an attribute -- it
 * travels as a string and is decoded here.
 */
function parseJson(value) {
    if (typeof value !== 'string' || value === '') {
        return null;
    }

    try {
        return JSON.parse(value);
    } catch {
        return null;
    }
}
