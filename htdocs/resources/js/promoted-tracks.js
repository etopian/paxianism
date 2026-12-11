// The Alpine scope of the "front page tracks" page of the admin
// panel: the drag & drop that reorders the curated list.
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
// track id in `data-track-id`): the component's list is a computed
// property, and a computed property is not a public property -- it
// is not on the client.
//
// The scope lives in a bundled module: the CSP-safe build of
// Alpine cannot parse a function body in an inline expression, and
// the browser globals it needs (`window`) are not part of the
// Alpine scope.

export function registerPromotedTracks(Alpine) {
    Alpine.data('promotedTracks', () => ({
        // The track being dragged.
        dragId: null,
        // The row under the pointer.
        dropTargetId: null,
        // 'before' or 'after' -- the pointer's half of the row.
        dropPosition: 'before',

        onDragStart(event, trackId) {
            if (trackId === null || trackId === undefined) {
                return;
            }

            this.dragId = trackId;
            this.dropTargetId = null;
            this.dropPosition = 'before';

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';

                // Firefox refuses to start a drag without a payload.
                event.dataTransfer.setData('text/plain', String(trackId));
            }
        },

        onDragOver(event, trackId) {
            if (this.dragId === null || this.dragId === trackId) {
                return;
            }

            // Allow the drop.
            event.preventDefault();

            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'move';
            }

            const rect = event.currentTarget.getBoundingClientRect();
            const offset = event.clientY - rect.top;

            this.dropTargetId = trackId;
            this.dropPosition = offset > rect.height / 2 ? 'after' : 'before';
        },

        onDrop(event, trackId) {
            event.preventDefault();

            const from = this.dragId;
            const position = this.dropPosition;

            this.onDragEnd();

            if (from === null || from === trackId) {
                return;
            }

            // The track ids, in their current order. They are read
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

            // Take the dragged track out...
            ids.splice(fromIndex, 1);

            let targetIndex = ids.indexOf(trackId);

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

            return Array.from(list.querySelectorAll('[data-track-id]')).map((element) =>
                Number(element.dataset.trackId),
            );
        },

        onDragEnd() {
            this.dragId = null;
            this.dropTargetId = null;
            this.dropPosition = 'before';
        },
    }));
}
