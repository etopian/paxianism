/**
 * The Turnstile gate of the global player (docs/TURNSTILE.md).
 *
 * When the server refuses to mint an audio URL for an UNVERIFIED
 * guest, the player dispatches the `turnstile-required` window
 * event; this module shows the widget, and once the browser solved
 * the challenge it hands the token to `GlobalPlayer::verifyHuman()`
 * (the server asks Cloudflare -- the token is untrusted input) and
 * announces `turnstile-verified`, which is what the player listens
 * for to retry the pending play or download.
 *
 * It lives in a MODULE because the CSP-safe build of Alpine cannot
 * parse a function body in an inline expression, and because the
 * widget's explicit rendering needs the Cloudflare API object --
 * which, like every browser global, an inline expression cannot
 * resolve either.
 *
 * The api.js script is injected LAZILY: a guest who only browses
 * never loads it. It reuses `window.turnstile` when the form
 * partial (`<x-turnstile-widget />`) already loaded it (implicit
 * mode ships the explicit API too).
 */
export function registerTurnstileGate(Alpine) {
    Alpine.data('turnstileGate', () => ({
        // Whether the strip is on screen.
        active: false,
        // The id `turnstile.render()` returns; null until rendered.
        widgetId: null,
        // The promise of the api.js injection, so a second show()
        // while the script is still loading does not inject twice.
        apiPromise: null,

        show() {
            if (this.active) return;
            this.active = true;
            // The widget container must be in the DOM (x-show only
            // hides it) before render() measures it.
            this.$nextTick(() => {
                this._render();
            });
        },

        hide() {
            this.active = false;
            if (this.widgetId !== null && window.turnstile) {
                // The widget is removed with the strip; a reset
                // keeps the NEXT solve clean (tokens are single-use
                // and the spent widget must not hand out its old
                // token again).
                try {
                    window.turnstile.reset(this.widgetId);
                } catch (error) {
                    // A removed widget throws on reset -- the strip
                    // is gone either way.
                }
            }
            this.widgetId = null;
        },

        async _render() {
            if (! this.$refs.box) return;
            if (this.widgetId !== null) return;

            const turnstile = await this._loadApi();
            if (! turnstile || ! this.$refs.box) return;
            if (this.widgetId !== null) return;

            this.widgetId = turnstile.render(this.$refs.box, {
                sitekey: this.$el.dataset.sitekey,
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                // The token is the browser's proof; the SERVER asks
                // Cloudflare whether it holds water.
                callback: (token) => {
                    this._submit(token);
                },
                'expired-callback': () => {
                    turnstile.reset(this.widgetId);
                },
                'error-callback': () => {
                    // The widget shows its own error copy; keep the
                    // strip up so the visitor can retry.
                    return true;
                },
            });
        },

        async _loadApi() {
            if (window.turnstile) return window.turnstile;

            if (! this.apiPromise) {
                this.apiPromise = new Promise((resolve, reject) => {
                    const script = document.createElement('script');
                    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
                    script.async = true;
                    script.onload = () => resolve(window.turnstile);
                    script.onerror = () => reject(new Error('turnstile api.js failed to load'));
                    document.head.appendChild(script);
                });
            }

            try {
                return await this.apiPromise;
            } catch (error) {
                this.apiPromise = null;
                return null;
            }
        },

        async _submit(token) {
            const ok = await this.$wire.verifyHuman(token);

            if (! ok) {
                // The server refused the token (a spent or forged
                // one). A fresh widget is the only way forward.
                this.hide();
                this.active = true;
                this.$nextTick(() => {
                    this._render();
                });
                return;
            }

            this.hide();
            // Bubbles to the window, where the player listens and
            // retries whatever the gate interrupted.
            this.$dispatch('turnstile-verified');
        },
    }));
}
