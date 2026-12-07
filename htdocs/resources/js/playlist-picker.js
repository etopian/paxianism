// The track picker of the profile's "new playlist" / "new album"
// modal.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body.
//
// The picked tracks are an Alpine array: the drag & drop sends the
// whole new order back to the server, which re-renders the list.

export function registerPlaylistPicker(Alpine) {
    Alpine.data('playlistPicker', (config = {}) => ({
        // The ids of the picked tracks, in their order.
        order: config.order ?? [],
        // The id of the row that is being dragged.
        dragging: null,

        // Drop the dragged row onto another one and tell the server
        // about the new order.
        async drop(targetId) {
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

            await this.$wire.setPlaylistTrackOrder(this.order);
        },

        // The server saved the order -- adopt it.
        applyOrder(order) {
            this.order = order;
        },
    }));
}
