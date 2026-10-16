<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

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
<script>
    (function () {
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
            } catch (e) {
                // localStorage can throw in private mode or
                // when storage is disabled -- fall back to
                // the system preference.
                if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            }
        }

        // Run on first paint.
        applyStoredAppearance();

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
                    // Push the saved choice back into
                    // the Flux reactive state so the
                    // NEXT livewire:navigated reads
                    // 'dark' / 'light' from
                    // Flux.appearance and does not
                    // fall back to 'system'. The Flux
                    // library exposes its reactive
                    // object as window.Flux after
                    // alpine:init fires; if it has
                    // not loaded yet, the assignment
                    // is a no-op (the next
                    // livewire:navigated will
                    // re-evaluate and the observer
                    // will catch it again).
                    if (window.Flux && typeof window.Flux.appearance !== 'undefined') {
                        window.Flux.appearance = shouldBeDark ? 'dark' : 'light';
                    }
                    // Restore the cleared
                    // localStorage.flux.appearance
                    // key so the Flux appearance
                    // script on the next full page
                    // reload also reads the right
                    // value.
                    localStorage.setItem('flux.appearance', shouldBeDark ? 'dark' : 'light');
                } catch (innerErr) { /* never let the observer throw */ }
            }).observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        } catch (obsErr) { /* MutationObserver unavailable -- best-effort */ }
    })();
</script>

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

{{-- The Flux appearance script is kept for backwards
     compatibility with the Flux UI library's reactive
     system, but the anti-flicker script above already
     set the class on <html> so this is a no-op on
     first paint. It exists so Flux's `$flux.appearance`
     and `$flux.dark` properties return the right value
     inside Alpine components (e.g. the settings page
     that shows a radio for the current mode). --}}
@fluxAppearance

@vite(['resources/css/app.css', 'resources/js/app.js'])
