// The Alpine scope of the "Related tracks" block in the track
// page's sidebar.
//
// The block's "add to playlist" button opens the LAYOUT-LEVEL
// modal (the same one the track card's kebab menu opens), so the
// block only has to dispatch the window event.
//
// The dispatch lives HERE, in a module, for two reasons: the
// CSP-safe build of Alpine cannot parse a function body in an
// inline expression, and the browser globals it needs (`window`)
// are not part of the Alpine scope -- an expression that names
// one fails at runtime with "Undefined variable: window" and
// takes the whole scope down with it.

export function registerRelatedTracks(Alpine) {
    Alpine.data('relatedTracks', () => ({
        // Open the "add to playlist" modal for the given track.
        addToPlaylist(trackId) {
            window.dispatchEvent(new CustomEvent('show-track-playlist', {
                detail: {
                    id: trackId,
                },
            }));
        },
    }));
}
