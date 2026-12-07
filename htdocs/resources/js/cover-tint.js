// The cover tint: the gradient behind a track's hero / sidebar.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body (and has no `typeof` either).
//
// The gradient follows the cover's ACTUAL colors: the server
// extracts four hex strings from the uploaded cover (a light and a
// dark derivative of each of the two dominant clusters) and stores
// them on the track. The light pair is used in dark mode, the dark
// pair in light mode.
//
// The mode is read from `window.Flux` -- the reactive object Flux
// exposes -- so the gradient follows the appearance toggle without
// a round trip. It is read inside a GETTER, so Alpine's reactivity
// re-evaluates the style when the mode changes.

export function registerCoverTint(Alpine) {
    Alpine.data('coverTint', (config = {}) => ({
        // The four hex strings, or null when the track has no cover
        // colors.
        //
        // The colors arrive as a JSON STRING (`colorsJson`), because
        // the expression language of the CSP-safe Alpine build has
        // no `JSON` -- an object literal in an attribute would be
        // parsed, but a `JSON.parse(...)` call would not (the
        // parser does not know the global). The string is decoded
        // here, in plain JavaScript.
        colors: config.colors ?? parseJson(config.colorsJson),
        // Whether the element also gets a border in the cover's
        // color (the sidebar does, the track hero does not).
        withBorder: config.withBorder ?? false,

        // Whether there is a tint at all.
        get hasCoverTint() {
            return Boolean(this.colors)
                && typeof this.colors === 'object'
                && typeof this.colors.color_one_light === 'string'
                && typeof this.colors.color_one_dark === 'string';
        },

        // The color of the top and the bottom of the gradient.
        get primaryColor() {
            if (! this.hasCoverTint) {
                return '';
            }

            return this.isDarkMode
                ? this.colors.color_one_light
                : this.colors.color_one_dark;
        },

        // The color in the middle of the gradient.
        get secondaryColor() {
            if (! this.hasCoverTint) {
                return '';
            }

            return this.isDarkMode
                ? this.colors.color_two_light
                : this.colors.color_two_dark;
        },

        // Is the app in dark mode right now?
        get isDarkMode() {
            return Boolean(window.Flux && window.Flux.dark);
        },

        // Scroll the comment list into view.
        //
        // The "Comments" stat in the sidebar is a link to the
        // comment list further down the page. It was an inline
        // `onclick` handler -- a plain HTML event handler is
        // blocked by a strict Content Security Policy, so it
        // lives here.
        scrollToComments() {
            const list = document.getElementById('comments-list');

            if (list && typeof list.scrollIntoView === 'function') {
                list.scrollIntoView({ behavior: 'smooth' });
            }
        },

        // The inline style of the element.
        get coverTintStyle() {
            if (! this.hasCoverTint) {
                return '';
            }

            const primary = this.primaryColor;
            const secondary = this.secondaryColor;

            let style = 'background-image: linear-gradient(180deg, '
                + primary + '7f 0%, '
                + secondary + '59 50%, '
                + primary + '40 100%)';

            if (this.withBorder) {
                style += '; border: 1px solid ' + primary + '59';
            }

            return style;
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
        const decoded = JSON.parse(value);

        // An empty payload is "no colors", not "an empty object".
        if (decoded === null || typeof decoded !== 'object' || Array.isArray(decoded)) {
            return null;
        }

        return decoded;
    } catch {
        return null;
    }
}
