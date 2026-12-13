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
 * THE TOKEN IS SOLVED ON PAGE LOAD, not on the first play: when
 * the server rendered the page with the gate up (the
 * `data-audio-gate="1"` marker on the player root), the scope's
 * `init()` shows the widget right away, so the challenge -- which
 * usually passes without interaction -- is out of the way (and
 * the `audio_token` cookie minted) long before the visitor
 * reaches for a play button. The `turnstile-required` event
 * remains as the catch-up path for a play that arrives before
 * the widget was solved.
 *
 * It lives in a MODULE because the CSP-safe build of Alpine cannot
 * parse a function body in an inline expression, and because the
 * widget's explicit rendering needs the Cloudflare API object --
 * which, like every browser global, an inline expression cannot
 * resolve either.
 *
 * THE THREE RULES THAT KEEP THE CONSOLE CLEAN (all three were real
 * production errors):
 *
 *  1. **api.js is loaded EXACTLY ONCE per page.** A page can
 *     already carry the script in IMPLICIT mode (the auth forms
 *     render `<x-turnstile-widget />`, which loads `api.js` without
 *     `?render=explicit`). Injecting a second one with different
 *     parameters creates a SECOND API instance: one of them owns
 *     the widget, the other does not know it -- `Cannot find Widget
 *     cf-chl-widget-…` and a broken postMessage handshake are the
 *     symptoms. So the loader reuses `window.turnstile` and, when a
 *     script tag is already on its way, WAITS for it instead of
 *     adding another.
 *  2. **A widget is torn down with `turnstile.remove()`, never with
 *     `reset()` on a widget whose DOM is gone.** Cloudflare says so
 *     itself in the `Cannot find Widget` message; `remove()` also
 *     deletes the iframe, so no orphaned frame keeps talking to a
 *     window that is no longer its parent (the
 *     `postMessage … target origin does not match the recipient
 *     window's origin` error).
 *  3. **The strip is `wire:ignore` in the view.** The gate lives
 *     inside the global player, a Livewire component that
 *     re-renders on every queue/like round trip; a morph that
 *     replaces the widget's DOM behind Cloudflare's back produces
 *     exactly the two errors above.
 */

const API_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
const EXPLICIT_SRC = API_SRC + '?render=explicit';

// The promise of the api.js load, shared by every scope on the page
// (and kept on `window` so a second Alpine scope -- or a re-init
// after `wire:navigate` -- never injects the script again).
const API_PROMISE_KEY = '__paxianismTurnstileApi';

/**
 * The api.js script tag that is ALREADY in the document, if any
 * (the auth forms load it in implicit mode).
 *
 * @returns {HTMLScriptElement|null}
 */
function existingApiScript() {
    const scripts = document.querySelectorAll('script[src]');

    for (const script of scripts) {
        if (script.src && script.src.indexOf(API_SRC) === 0) {
            return script;
        }
    }

    return null;
}

/**
 * Resolve `window.turnstile`, injecting the script at most once per
 * page and waiting for one that is already loading.
 *
 * @returns {Promise<object|null>} the API object, or null when the
 *   script could not be loaded (the strip then stays up with the
 *   Cloudflare error the visitor can retry from).
 */
function loadTurnstileApi() {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    if (window[API_PROMISE_KEY]) {
        return window[API_PROMISE_KEY];
    }

    window[API_PROMISE_KEY] = new Promise((resolve, reject) => {
        const settle = () => {
            if (window.turnstile) {
                resolve(window.turnstile);

                return true;
            }

            return false;
        };

        // A script tag is already there (implicit mode from the auth
        // form partial): it may be mid-flight, so wait for it
        // instead of loading a second API instance.
        const existing = existingApiScript();
        if (existing) {
            const poll = () => {
                if (! settle()) {
                    window.setTimeout(poll, 50);
                }
            };

            existing.addEventListener('load', poll);
            existing.addEventListener('error', () => reject(new Error('turnstile api.js failed to load')));
            poll();

            return;
        }

        const script = document.createElement('script');
        script.src = EXPLICIT_SRC;
        script.async = true;
        script.onload = () => {
            if (! settle()) {
                reject(new Error('turnstile api.js loaded without an API object'));
            }
        };
        script.onerror = () => reject(new Error('turnstile api.js failed to load'));
        document.head.appendChild(script);
    });

    return window[API_PROMISE_KEY];
}

export function registerTurnstileGate(Alpine) {
    Alpine.data('turnstileGate', () => ({
        // Whether the strip is on screen.
        active: false,
        // The id `turnstile.render()` returns; null until rendered.
        widgetId: null,
        // Guards against a second render() while one is in flight
        // (the API load is async, so two `show()` calls in a row
        // would otherwise render two widgets into the same box).
        rendering: false,

        init() {
            // THE TOKEN IS SOLVED ON PAGE LOAD. The server renders
            // `data-audio-gate="1"` on the player root when THIS
            // visitor (a guest, an unmarked session) still owes the
            // human check -- so the widget comes up immediately,
            // not at the first play. A fresh marker is accurate by
            // construction: it was rendered for this request. A
            // signed-in account, a verified session, and a
            // deployment without Turnstile all render "0" (or no
            // strip at all), so they never load the Cloudflare
            // script.
            const player = this.$el.closest('[data-audio-gate]');

            if (player && player.dataset.audioGate === '1') {
                this.show();
            }
        },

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
            this._removeWidget();
        },

        // Alpine tears the scope down with its element (a
        // `wire:navigate` swap, a page reload): the widget must go
        // with it, or its iframe keeps talking to a window that is
        // no longer there.
        destroy() {
            this._removeWidget();
        },

        /**
         * Tear the widget down the way Cloudflare asks for:
         * `turnstile.remove(id)` deletes the widget AND its iframe.
         * `reset()` is deliberately NOT used here -- it only refreshes
         * a widget that is still mounted and logs
         * `Cannot find Widget …` when it is not.
         */
        _removeWidget() {
            const id = this.widgetId;
            const turnstile = window.turnstile;
            this.widgetId = null;

            if (! turnstile || id === null || id === undefined) {
                this._clearBox();

                return;
            }

            try {
                turnstile.remove(id);
            } catch (error) {
                // An already removed widget throws; the strip is
                // gone either way.
            }

            this._clearBox();
        },

        /**
         * Drop whatever Cloudflare left in the box (a widget whose
         * `remove()` failed, a frame a morph detached). A stale
         * frame is what produces the postMessage origin error.
         */
        _clearBox() {
            const box = this.$refs.box;
            if (! box) return;

            while (box.firstChild) {
                box.removeChild(box.firstChild);
            }
        },

        async _render() {
            if (this.rendering) return;
            if (this.widgetId !== null) return;
            if (! this.$refs.box) return;

            const sitekey = this.$el.dataset.sitekey;
            if (! sitekey) return;

            this.rendering = true;

            try {
                const turnstile = await loadTurnstileApi();

                // The strip may have been hidden (or the element
                // replaced) while the script was loading.
                if (! turnstile || ! this.active || ! this.$refs.box) return;
                if (this.widgetId !== null) return;

                this._clearBox();

                this.widgetId = turnstile.render(this.$refs.box, {
                    sitekey: sitekey,
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    // The token is the browser's proof; the SERVER asks
                    // Cloudflare whether it holds water.
                    callback: (token) => {
                        this._submit(token);
                    },
                    'expired-callback': () => {
                        if (this.widgetId === null || ! window.turnstile) return;

                        try {
                            window.turnstile.reset(this.widgetId);
                        } catch (error) {
                            // The widget is gone; the strip goes too.
                        }
                    },
                    'error-callback': () => {
                        // The widget shows its own error copy; keep the
                        // strip up so the visitor can retry.
                        return true;
                    },
                });
            } catch (error) {
                // A failed load must not throw into the console (the
                // browser smoke tests fail on ANY console output) --
                // the strip simply stays up without a widget.
                this.widgetId = null;
            } finally {
                this.rendering = false;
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
