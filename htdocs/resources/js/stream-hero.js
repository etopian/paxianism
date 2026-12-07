// The scope of the front page's HERO banner.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body.
//
// The banner itself is only a thin wrapper: the state (dismissed or
// not) lives in the `streamHero` Alpine STORE
// (`resources/js/hero-banner.js`), because the header -- a
// different Alpine scope, rendered on every page -- has to agree
// with the banner about it.

export function registerStreamHero(Alpine) {
    Alpine.data('streamHeroBanner', () => ({
        // Close the banner and remember it.
        dismiss() {
            Alpine.store('streamHero').dismiss();
        },
    }));
}
