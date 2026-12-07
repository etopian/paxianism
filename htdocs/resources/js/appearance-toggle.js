// The dark / light mode toggle.
//
// The whole scope lives HERE, in a bundled module, instead of in
// an inline `x-data` object in the Blade view. That is not a
// style choice: with `livewire.csp_safe` on, Livewire ships the
// CSP-safe build of Alpine, and its expression parser cannot
// evaluate a function body (`init() { ... }`, `toggle() { ... }`)
// -- it only understands literals, property access, calls, ternaries
// and assignments. An inline object with methods is a parse error
// in that build, and the button silently stops working.
//
// The behaviour is unchanged -- see the long comment in
// `resources/views/components/appearance-toggle.blade.php` for the
// contract (the localStorage keys, the cookie the server reads and
// the Flux reactive state).

/**
 * Whether the page is currently in dark mode.
 */
function isDarkMode() {
    return document.documentElement.classList.contains('dark');
}

/**
 * Persist the choice under both localStorage keys.
 *
 * - `flux-appearance` is OUR key (read by the anti-flicker script in
 *   `resources/views/partials/head.blade.php`);
 * - `flux.appearance` is the Flux library's key (read by the Flux
 *   appearance script on the next full page load).
 */
function persistAppearance(value) {
    try {
        window.localStorage.setItem('flux-appearance', value);
        window.localStorage.setItem('flux.appearance', value);
    } catch (e) {
        // Private mode / quota -- best effort.
    }
}

/**
 * Mirror the choice into a cookie.
 *
 * The SERVER renders the `class` attribute on <html> from it (see
 * `App\Support\Appearance`), because Livewire's `wire:navigate` swap
 * strips the class attribute off <html> -- the new page is inserted
 * and style-computed before the class is back, so it briefly paints
 * in light mode.
 */
function persistAppearanceCookie(value) {
    try {
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';

        document.cookie = 'paxianism-appearance=' + value
            + '; path=/; max-age=31536000; SameSite=Lax' + secure;
    } catch (e) {
        // Cookies disabled -- best effort.
    }
}

/**
 * Keep the Flux library's reactive state in sync.
 *
 * This is the important one. The Flux library registers
 * `livewire:navigated -> applyAppearance(Flux.appearance)` and its
 * reactive value starts life as 'system'. While it is 'system',
 * EVERY page transition makes Flux clear `localStorage.flux.appearance`
 * and repaint the page from the OS preference -- which is why
 * pressing a header link while in light mode flipped the whole app
 * to dark.
 *
 * Writing the reactive value makes Flux apply the user's own choice
 * on the next transition instead of the system one. It is wrapped in
 * try/catch and runs last so that a failure here can never stop the
 * toggle from working.
 */
function syncFluxAppearance(value) {
    try {
        if (window.Flux && typeof window.Flux.appearance !== 'undefined') {
            window.Flux.appearance = value;
        }
    } catch (e) {
        // Never let the sync break the toggle.
    }
}

export function registerAppearanceToggle(Alpine) {
    Alpine.data('appearanceToggle', () => ({
        isDark: isDarkMode(),

        init() {
            // Keep `isDark` in sync with the real class on <html>,
            // so the icon and the aria attributes stay correct even
            // if the OS theme changes (or another script flips it)
            // out from under us.
            this.observer = new MutationObserver(() => {
                this.isDark = isDarkMode();
            });

            this.observer.observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        },

        destroy() {
            // Disconnect the observer when the component is torn
            // down. Without this, every `wire:navigate` transition
            // that re-creates the toggle (the landing page and the
            // in-app header use different persist keys) leaves
            // another observer running against a dead Alpine scope.
            if (this.observer) {
                this.observer.disconnect();
            }
        },

        toggle() {
            const html = document.documentElement;
            const nextIsDark = !html.classList.contains('dark');
            const value = nextIsDark ? 'dark' : 'light';

            // 1. Flip the class first so the UI reacts immediately
            //    and does not depend on anything below succeeding.
            html.classList.toggle('dark');
            this.isDark = nextIsDark;

            // 2. Persist the choice (localStorage + the cookie the
            //    server reads).
            persistAppearance(value);
            persistAppearanceCookie(value);

            // 3. Sync the Flux reactive state LAST, so a failure
            //    here can never stop the toggle from working.
            syncFluxAppearance(value);
        },
    }));
}
