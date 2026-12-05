// The state of the front page's HERO banner.
//
// The banner (the mission panel a visitor sees before signing in)
// can be dismissed. The decision belongs to the BROWSER -- it is a
// personal preference, not something the server needs to know --
// so it lives in the local storage.
//
// Two surfaces need to agree on it:
//
//   - the banner itself (resources/views/livewire/stream/index.blade.php),
//     which shows and hides;
//   - the header (resources/views/components/app-header.blade.php),
//     which offers a small button that brings the banner BACK once
//     it was dismissed.
//
// They are different Alpine scopes (the header is rendered on every
// page, the banner only on the front page), so the state travels
// through this store and the store is the single source of truth.
//
// Registered from resources/js/app.js during `alpine:init`, so the
// store exists before any component reads it.

export const HERO_STORAGE_KEY = 'paxianism:stream-hero-dismissed';

/**
 * Whether the visitor dismissed the banner in a previous visit.
 */
function readDismissed() {
    try {
        return window.localStorage.getItem(HERO_STORAGE_KEY) === '1';
    } catch (e) {
        // Private mode / storage disabled -- treat it as "not
        // dismissed", so the banner is simply shown again.
        return false;
    }
}

export function registerHeroBannerStore(Alpine) {
    Alpine.store('streamHero', {
        // True when the visitor closed the banner.
        dismissed: readDismissed(),

        /**
         * Close the banner and remember it.
         */
        dismiss() {
            this.dismissed = true;

            try {
                window.localStorage.setItem(HERO_STORAGE_KEY, '1');
            } catch (e) {
                // Storage is not available: the banner comes back on
                // the next visit, which is the best we can do.
            }
        },

        /**
         * Bring the banner back and forget the dismissal.
         */
        restore() {
            this.dismissed = false;

            try {
                window.localStorage.removeItem(HERO_STORAGE_KEY);
            } catch (e) {
                // Nothing to clean up.
            }
        },
    });
}
