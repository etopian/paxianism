// The Alpine scopes of the TRENDING ALBUMS:
//
//  - `trendingAlbums` -- the drag & drop that reorders the curated
//    list on the admin page (`/admin/trending`);
//  - `trendingAlbumTile` -- the play button of a tile of the "Hear
//    what's trending" row on the front page (and of the explore
//    page).
//
// Native HTML5 drag and drop is used (no library): the row is the
// drag source, the row under the pointer is the drop target, and
// the pointer's position inside the target decides whether the
// item lands BEFORE or AFTER it.
//
// The list is rendered by the server, so a drop does not move a
// row on its own -- the whole new order travels to the server,
// which persists it and re-renders the list.
//
// The current order is read from the MARKUP (the rows carry their
// album id in `data-album-id`): the component's list is a computed
// property, and a computed property is not a public property -- it
// is not on the client.
//
// The scopes live in a bundled module: the CSP-safe build of
// Alpine cannot parse a function body in an inline expression, and
// the browser globals they need (`window`) are not part of the
// Alpine scope.

export function registerTrendingAlbums(Alpine) {
    Alpine.data('trendingAlbums', () => ({
        // The album being dragged.
        dragId: null,
        // The row under the pointer.
        dropTargetId: null,
        // 'before' or 'after' -- the pointer's half of the row.
        dropPosition: 'before',

        onDragStart(event, albumId) {
            if (albumId === null || albumId === undefined) {
                return;
            }

            this.dragId = albumId;
            this.dropTargetId = null;
            this.dropPosition = 'before';

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';

                // Firefox refuses to start a drag without a payload.
                event.dataTransfer.setData('text/plain', String(albumId));
            }
        },

        onDragOver(event, albumId) {
            if (this.dragId === null || this.dragId === albumId) {
                return;
            }

            // Allow the drop.
            event.preventDefault();

            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'move';
            }

            const rect = event.currentTarget.getBoundingClientRect();
            const offset = event.clientY - rect.top;

            this.dropTargetId = albumId;
            this.dropPosition = offset > rect.height / 2 ? 'after' : 'before';
        },

        onDrop(event, albumId) {
            event.preventDefault();

            const from = this.dragId;
            const position = this.dropPosition;

            this.onDragEnd();

            if (from === null || from === albumId) {
                return;
            }

            // The album ids, in their current order. They are read
            // from the MARKUP: the list is rendered by the server,
            // so the rows ARE the current order. The component's
            // list is a computed property, and a computed property
            // is not a public property -- it is not on the client,
            // and reading it would leave the drop with an empty
            // list (and nothing would move).
            const ids = this.orderOf(event.currentTarget);
            const fromIndex = ids.indexOf(from);

            if (fromIndex === -1) {
                return;
            }

            // Take the dragged album out...
            ids.splice(fromIndex, 1);

            let targetIndex = ids.indexOf(albumId);

            if (targetIndex === -1) {
                return;
            }

            if (position === 'after') {
                targetIndex += 1;
            }

            // ...and drop it back in at its new place.
            ids.splice(targetIndex, 0, from);

            // Persist the new order on the server. The list is
            // re-rendered from the server's answer, so the rows move
            // with it.
            this.$wire.call('reorder', ids);
        },

        /**
         * The ids of the rows, in the order the markup lists them.
         *
         * @param {Element|null} row  the row the event happened on.
         * @returns {number[]}
         */
        orderOf(row) {
            const list = row && row.closest ? row.closest('ul') : null;

            if (!list) {
                return [];
            }

            return Array.from(list.querySelectorAll('[data-album-id]')).map((element) =>
                Number(element.dataset.albumId),
            );
        },

        onDragEnd() {
            this.dragId = null;
            this.dropTargetId = null;
            this.dropPosition = 'before';
        },
    }));

    // One tile of the trending row.
    //
    // The play button REPLACES the queue with the album's tracks
    // and starts the first one: it dispatches the same
    // `playlist-queue-replace` window event the playlist page's
    // "Replace" answer dispatches, and the global player's Alpine
    // layer does the server call (`playTracksAsQueue`) -- the
    // server drops the tracks the visitor may not hear.
    //
    // The ids travel as a JSON STRING (`idsJson`): the expression
    // language of the CSP-safe Alpine build has no `JSON` global,
    // so an array in an attribute would be decoded by a
    // `JSON.parse(...)` call the parser cannot evaluate -- and the
    // whole scope would die with "Undefined variable: JSON".
    Alpine.data('trendingAlbumTile', (config = {}) => ({
        ids: parseJson(config.idsJson) ?? [],

        play() {
            if (! Array.isArray(this.ids) || this.ids.length === 0) {
                return;
            }

            window.dispatchAppEvent('playlist-queue-replace', { ids: this.ids });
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
