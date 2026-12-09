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
// WITHOUT a cover there are no colors to read -- the view sends an
// EMPTY JSON ARRAY (`[]`) -- and the factory falls back to the
// DEFAULT brand gradient: violet into rose, the same palette as the
// logo, the front-page hero and the track page's own fallback hero
// tint. A cover-less track's sidebar is therefore tinted like any
// other, just with the brand palette instead of a cover palette.
//
// The mode is read from `window.Flux` -- the reactive object Flux
// exposes -- so the gradient follows the appearance toggle without
// a round trip. It is read inside a GETTER, so Alpine's reactivity
// re-evaluates the style when the mode changes.

// The DEFAULT brand gradient stops for a track without a cover:
// LIGHT stops (violet-400 / rose-400) read on the dark page, DEEP
// stops (violet-900 / rose-900) on the white one -- the same
// pairing the cover-derived colors use.
// The brand palette -- what a track WITHOUT cover colors falls
// back to. The same four colors the server keeps in
// `App\Support\CoverColorExtractor::DEFAULTS` (the edit modal's
// color pickers show the server's copy): the violet and the rose
// of the site's logo. The two MUST agree -- a card without
// colors paints itself with these, and the pickers show those.
const DEFAULT_TINT = {
    dark: { primary: '#a78bfa', secondary: '#fb7185' },
    light: { primary: '#4c1d95', secondary: '#881337' },
};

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
        // Whether the gradient fades to a SLIGHT VARIATION OF THE
        // PRIMARY (the same hex at 25% alpha) instead of into the
        // SECONDARY cover color. The SoundCloud track card passes
        // `primaryOnly: true` -- the user asked for the card to be
        // "a gradient based on only the primary color with a
        // slight variation of the primary color, ex:
        // linear-gradient(180deg, #a78bfa7f 0%, #a78bfa3f 100%)".
        // The track sidebar (the other consumer of this factory)
        // keeps the primary -> secondary pair.
        primaryOnly: config.primaryOnly ?? false,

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
            // WITH a cover: the server-extracted pair, picked for the
            // current mode. WITHOUT one (the view sends an empty JSON
            // array, which `parseJson` turns into null): the DEFAULT
            // brand gradient -- violet into rose -- so a cover-less
            // track's sidebar is tinted like every other, just with
            // the brand palette. `hasCoverTint` stays FALSE in that
            // case on purpose: the flag means "the tint is derived
            // from a COVER", and tests and debugging use it to tell
            // the two apart.
            //
            // The gradient is TWO colors -- the primary at the top
            // fading into the secondary at the bottom (the user
            // asked: "make the gradient only two colors" -- the old
            // three-stop ramp read the primary twice, top AND
            // bottom, so it looked like more than two colors). The
            // alpha fades 50% -> 25% so the tint reads at the top
            // and dissolves at the bottom (a transparent bottom
            // stop once made the page background show through and
            // the block read as "black at the bottom" -- 25% keeps
            // the color visible).
            //
            // The SOUNDCloud CARD overrides this shape: it passes
            // `primaryOnly: true` and gets a PRIMARY-ONLY fade (see
            // the branch below). The sidebar keeps the two-color
            // pair.
            const hasColors = this.hasCoverTint;
            const fallback = this.isDarkMode ? DEFAULT_TINT.dark : DEFAULT_TINT.light;

            const primary = hasColors ? this.primaryColor : fallback.primary;

            // CARD ONLY (`primaryOnly: true`): one color -- the
            // primary fading into a slight variation of itself
            // (the same hex at 25% alpha, `7f` -> `3f`). The user's
            // example IS the default-brand shape:
            // `linear-gradient(180deg, #a78bfa7f 0%, #a78bfa3f
            // 100%)`. The secondary color is NOT in the card's
            // gradient.
            if (this.primaryOnly) {
                let cardStyle = 'background-image: linear-gradient(180deg, '
                    + primary + '7f 0%, '
                    + primary + '3f 100%)';

                if (this.withBorder) {
                    cardStyle += '; border: 1px solid ' + primary + '59';
                }

                return cardStyle;
            }

            const secondary = hasColors ? this.secondaryColor : fallback.secondary;

            let style = 'background-image: linear-gradient(180deg, '
                + primary + '7f 0%, '
                + secondary + '40 100%)';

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
