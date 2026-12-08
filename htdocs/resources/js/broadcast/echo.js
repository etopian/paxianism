// Laravel Echo bootstrap (Laravel Reverb, the official broadcaster).
//
// The connection is GATED: it only starts when the server rendered a
// `window.BroadcastConfig` payload -- which the head partial does ONLY
// for a signed-in user AND only when `BROADCAST_CONNECTION=reverb`.
// Everywhere else (guests, the test suite, the browser smoke tests,
// a deployment with the `log` broadcaster) this module is a no-op, so
// a page never opens a WebSocket nobody is listening on and the
// console stays clean -- the smoke tests fail on console output, and
// a flappy "WebSocket connection failed" would fail every one of
// them.
//
// The config travels as a JSON STRING (`@js(...)`, decoded here) --
// the CSP-safe Alpine build cannot parse an object literal in an
// attribute, and a payload that travels as data goes as a string.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function initBroadcasting() {
    if (window.Echo || ! window.BroadcastConfig) {
        return;
    }

    const config = window.BroadcastConfig;

    window.Pusher = Pusher;

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.secure,
        disableStats: true,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: {
            headers: {
                // The layouts carry the standard csrf-token meta tag.
                'X-CSRF-Token': document
                    .querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        },
    });
}
