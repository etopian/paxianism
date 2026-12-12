<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

{{-- The navigate-away guard's confirm() text (in-app wire:navigate
     while an upload is still in flight). The JS module
     (resources/js/navigate-away.js) reads this tag -- a module
     cannot call Blade's __(). The real-unload dialog (tab close,
     refresh) is the browser's own generic one and cannot be
     customised, so this message only ever shows for in-app
     navigation. --}}
<meta name="unsaved-navigation" content="{{ __('An upload is still in progress. Leaving this page will lose it. Leave anyway?') }}" />

{{-- Anti-flicker script for dark / light mode.

     THIS SCRIPT MUST BE THE FIRST THING IN <HEAD> --
     it has to run BEFORE the @font-face styles, the
     Flux @fluxAppearance script, the app.css vite
     bundle, and the Livewire styles, otherwise a
     light-mode user (or a user whose OS is light but
     the localStorage value is also light) sees a
     brief flash of the dark variant on every page
     load as the styles are calculated against the
     wrong initial class.

     The script is intentionally tiny and synchronous
     -- no defer, no async, no module. The browser
     blocks parsing of the rest of the head until
     this is done, which is the whole point: the
     `dark` class on <html> is set BEFORE any
     style computation that depends on it.

     The localStorage key is `flux-appearance`
     (single source of truth used by:
     - this anti-flicker script (read on first paint)
     - the Flux @fluxAppearance script (read again on
       alpine:init, kept for backwards compatibility
       with any Flux-managed components that watch
       `Flux.appearance`)
     - the toggle button (read on click, written on
       toggle to persist the choice across page
       loads).

     For first-time visitors with no localStorage
     value, we fall back to the system preference
     (`prefers-color-scheme: dark`) so the page
     matches the OS theme out of the box. --}}
<script nonce="{{ app(\App\Support\Csp::class)->nonce() }}">
    (function () {
        // Mirror the resolved appearance into a cookie.
        //
        // The SERVER has to know the mode: Livewire's
        // `wire:navigate` swap syncs the <html> element's
        // attributes from the page it fetches, and the `dark`
        // class is added by JavaScript at runtime -- so the
        // fetched page's <html> tag carries no class attribute
        // and Livewire REMOVES the live `dark` class for the
        // duration of the swap. The new content is inserted
        // (and style-computed) inside that window, so it briefly
        // paints in light mode: a white flash over the page and
        // the cards' borders animating back to dark.
        //
        // The server renders the class from this cookie (see
        // `App\Support\Appearance`), so the fetched page carries
        // `class="dark"` and Livewire keeps it. The cookie is a
        // MIRROR -- localStorage stays the source of truth and
        // the script below still sets the class before the first
        // paint.
        function persistAppearance(isDark) {
            try {
                var secure = window.location.protocol === 'https:' ? '; Secure' : '';
                document.cookie = 'paxianism-appearance=' + (isDark ? 'dark' : 'light')
                    + '; path=/; max-age=31536000; SameSite=Lax' + secure;
            } catch (e) { /* cookies disabled -- best-effort */ }
        }

        // Apply the saved choice to the <html> class.
        // Runs synchronously at the top of <head> so
        // the dark class is set BEFORE any style
        // computation that depends on it (no flash).
        function applyStoredAppearance() {
            try {
                var stored = localStorage.getItem('flux-appearance');
                var fluxStored = localStorage.getItem('flux.appearance');
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                // Use the saved choice if either localStorage
                // key has a value; otherwise fall back to the
                // system preference. We read BOTH keys so a
                // value written by the previous
                // implementation (flux.appearance, the Flux
                // library's key) is also respected.
                var isDark = stored === 'dark' || fluxStored === 'dark' || (
                    stored === null && fluxStored === null && prefersDark
                );

                if (isDark) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }

                persistAppearance(isDark);
            } catch (e) {
                // localStorage can throw in private mode or
                // when storage is disabled -- fall back to
                // the system preference.
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
                persistAppearance(prefersDark);
            }
        }

        // Run on first paint.
        applyStoredAppearance();

        // Keep the mirrored cookie in sync when the OS theme
        // changes. In the "system" mode the page follows the OS,
        // so the cookie has to follow it too -- otherwise the
        // server would render the OLD class on the next
        // `wire:navigate` and the page would flash again.
        try {
            window.matchMedia('(prefers-color-scheme: dark)')
                .addEventListener('change', function () { applyStoredAppearance(); });
        } catch (e) { /* older browsers -- best-effort */ }

        // Safety net: a MutationObserver on the
        // `dark` class on <html> that fires in a
        // microtask AFTER any synchronous listener
        // on the `livewire:navigated` event has
        // run. The Flux library registers its own
        // `livewire:navigated` handler that calls
        // `applyAppearance('system')` (which clears
        // `localStorage.flux.appearance` and uses
        // `prefers-color-scheme`) whenever its own
        // reactive `Flux.appearance` is 'system' --
        // which is the default when our toggle
        // hasn't told Flux about the user's
        // choice. That handler runs AFTER any
        // listener we register on the same event
        // (because we register at the top of
        // <head> and Flux registers on alpine:init
        // which fires later), so a sync
        // livewire:navigated listener alone
        // cannot win the race. The
        // MutationObserver fires AFTER both
        // listeners have completed, so by the time
        // it runs the class on <html> is whatever
        // the LAST listener (Flux's) set it to.
        // We compare it to the saved choice and
        // restore if it doesn't match.
        //
        // We also push the saved choice back into
        // the Flux reactive state so the NEXT
        // `livewire:navigated` reads 'dark' /
        // 'light' from `Flux.appearance` instead
        // of 'system', breaking the cycle.
        try {
            new MutationObserver(function () {
                try {
                    var stored = localStorage.getItem('flux-appearance');
                    var fluxStored = localStorage.getItem('flux.appearance');
                    // If neither key has a value, the user
                    // has not made an explicit choice --
                    // leave the class alone (it is the
                    // system preference, which the Flux
                    // library's handler set).
                    if (stored === null && fluxStored === null) {
                        return;
                    }
                    var shouldBeDark = stored === 'dark' || fluxStored === 'dark';
                    var saved = shouldBeDark ? 'dark' : 'light';

                    // Push the saved choice into the Flux
                    // reactive state FIRST, unconditionally.
                    //
                    // The Flux library's own `livewire:navigated`
                    // handler calls `applyAppearance(Flux.appearance)`.
                    // While that value is 'system' (the default
                    // until somebody tells Flux otherwise) the
                    // handler CLEARS `localStorage.flux.appearance`
                    // and repaints the page from the OS preference
                    // -- which is how "light mode" turned into
                    // "dark mode" every time a header link was
                    // pressed. Syncing the reactive state here
                    // means Flux's handler applies the user's
                    // choice from then on, so it stops fighting
                    // us entirely.
                    //
                    // This has to run even when the class already
                    // matches: that is exactly the state we were
                    // in before (Flux had not touched the class
                    // yet, but its reactive state was still
                    // 'system').
                    //
                    // The Flux library exposes its reactive object
                    // as `window.Flux` after alpine:init fires; if
                    // it has not loaded yet the assignment is a
                    // no-op and the next livewire:navigated will
                    // re-evaluate and the observer will catch it
                    // again.
                    if (window.Flux && typeof window.Flux.appearance !== 'undefined'
                        && window.Flux.appearance !== saved) {
                        window.Flux.appearance = saved;
                    }

                    var currentlyDark = document.documentElement.classList.contains('dark');
                    if (shouldBeDark === currentlyDark) {
                        return;
                    }
                    // Restore the class. The user's
                    // saved choice wins.
                    if (shouldBeDark) {
                        document.documentElement.classList.add('dark');
                    } else {
                        document.documentElement.classList.remove('dark');
                    }
                    // Restore the cleared
                    // localStorage.flux.appearance
                    // key so the Flux appearance
                    // script on the next full page
                    // reload also reads the right
                    // value.
                    localStorage.setItem('flux.appearance', saved);
                } catch (innerErr) { /* never let the observer throw */ }
            }).observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        } catch (obsErr) { /* MutationObserver unavailable -- best-effort */ }
    })();
</script>

{{-- The SEO metadata.

     The page component fills `App\Support\SeoContext` during its
     `render()` -- and the component renders BEFORE the layout, so
     the payload is in place by the time this partial reads it.

     A page WITHOUT a payload is a page that is not in the sitemap
     (the dashboard, the library, the messages, the search
     results, ...). Those are not for a search engine, so they
     carry a `noindex` directive. --}}
@php($seoPayload = app(\App\Support\SeoContext::class)->payload())

<title>
    {{ filled($seoPayload['title'] ?? null)
        ? $seoPayload['title']
        : (filled($title ?? null) ? $title.' - '.config('app.name', 'Paxianism') : config('app.name', 'Paxianism')) }}
</title>

@if (filled($seoPayload))
    <x-seo-meta :seo="$seoPayload" />
@else
    <meta name="robots" content="noindex, follow">
@endif

{{-- Favicons. The icon set lives in `public/` and was
     generated with favicon.io: an `.ico` holding the 16x16 and
     32x32 sizes, matching PNGs for the two legacy sizes, an
     Apple touch icon, and the Android / PWA set.

     The `<link>` order matters. Modern browsers pick the LAST
     matching `rel="icon"` they understand, so the PNG entries are
     listed before the `.ico` and the most specific `sizes` wins.
     The `.ico` entry stays last as the catch-all fallback for
     anything that cannot read the PNGs.

     There is deliberately no SVG icon: the previous
     `public/favicon.svg` was the starter kit's Laravel mark, and
     browsers that support SVG favicons would have kept showing
     that instead of this one. The file was removed along with
     its `<link>` tag.

     The web manifest gives Android / PWA installs the 192x192 and
     512x512 icons; `name` / `short_name` mirror `APP_NAME`. --}}
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#ffffff">

@fonts

{{-- The broadcaster config for the signed-in user. The payload only
     exists when the REVERB connection is configured -- every other
     state (guests, the test suite, a `log` broadcaster) leaves
     `window.BroadcastConfig` unset, and resources/js/broadcast/echo.js
     then never opens a socket. That is the gate that keeps the
     console -- and the browser smoke tests -- clean: a page that
     cannot subscribe to anything must not try. The script carries
     the CSP nonce like every other inline script. --}}
@auth
    @if (\App\Support\Reverb::configured())
        <script nonce="{{ app(\App\Support\Csp::class)->nonce() }}">window.BroadcastConfig = @js(\App\Support\Reverb::browserConfig());</script>
    @endif
@endauth

{{-- The Flux appearance script is kept for backwards
     compatibility with the Flux UI library's reactive
     system, but the anti-flicker script above already
     set the class on <html> so this is a no-op on
     first paint. It exists so Flux's `$flux.appearance`
     and `$flux.dark` properties return the right value
     inside Alpine components (e.g. the settings page
     that shows a radio for the current mode). --}}
@fluxAppearance(['nonce' => app(\App\Support\Csp::class)->nonce()])

@vite(['resources/css/app.css', 'resources/js/app.js'])
