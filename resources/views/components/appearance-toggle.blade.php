{{-- Dark / light mode toggle button.

     This partial is rendered in BOTH the landing
     header AND the in-app header (dashboard,
     library, etc.) so a user can switch mode from
     any page.

     Persistence contract:
     - The anti-flicker script in
       resources/views/partials/head.blade.php
       reads localStorage.flux-appearance and
       sets the dark class on html on first paint.
     - The click handler:
       1. Toggles the dark class on html directly.
       2. Writes the new value to BOTH
          localStorage.flux-appearance (our key,
          read by the anti-flicker script) AND
          localStorage.flux.appearance (the Flux
          library key, read by the Flux appearance
          script on the next full page load).
       3. Writes the new value into the Flux
          library's reactive state
          (window.Flux.appearance) so the Flux
          library applies the user's choice on
          the next page transition instead of
          falling back to the OS preference.
     - A MutationObserver keeps isDark in sync
       with the actual class on html, so the
       icon and aria attributes stay correct
       even if the OS theme changes out from
       under us. It is disconnected in destroy()
       so re-created toggles do not leak
       observers.

     The Flux livewire:navigated problem:
     The Flux library's compiled JS registers
     inside its alpine:init block:
       document.addEventListener(
         "livewire:navigated",
         () => t(e.appearance)
       )
     where e.appearance is the Flux library's
     own reactive state (initialized to
     localStorage.flux.appearance or "system").
     If e.appearance is "system", t() calls
     applyAppearance("system") which CLEARS
     localStorage.flux.appearance and uses
     prefers-color-scheme. Without intervention,
     every wire:navigate transition would reset
     the saved choice to the OS preference --
     which is what made the app flip to dark
     mode whenever a header link was pressed
     while the user was in light mode.

     Why we DO write window.Flux.appearance now:
     An earlier attempt (commit 6cd3c19) assigned
     to the reactive state too, but it was
     reverted (commit 4310ed4) because the
     assignment came FIRST in the handler and
     could abort the rest of it -- the local
     storage writes never ran and the toggle
     appeared to do nothing.

     The order is what matters, not the
     assignment itself:
       1. flip the class (immediate feedback),
       2. persist to localStorage (and mirror it into a
          cookie, so the server can render the class on
          <html> -- see App\Support\Appearance),
       3. sync the reactive state.
     Step 3 is wrapped in try/catch and runs
     last, so it can never stop the toggle from
     working. Writing the reactive value makes
     the Flux library's own livewire:navigated
     handler apply the user's choice, so the
     "system" fallback never fires and the
     fight with the anti-flicker script's
     MutationObserver is over.

     The anti-flicker script in
     resources/views/partials/head.blade.php
     performs the same sync as a safety net, for
     a mode picked somewhere else (e.g. the
     Appearance settings page, which binds
     x-model="$flux.appearance"). --}}
<button
    type="button"
    x-data="{
        isDark: document.documentElement.classList.contains('dark'),
        init() {
            this.observer = new MutationObserver(() => {
                this.isDark = document.documentElement.classList.contains('dark');
            }).observe(document.documentElement, {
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

            // 2. Persist the choice under both keys: ours (read by
            //    the anti-flicker script) and the Flux library's
            //    (read by the Flux appearance script on the next
            //    full page load).
            try {
                localStorage.setItem('flux-appearance', value);
                localStorage.setItem('flux.appearance', value);
            } catch (e) { /* private mode / quota -- best-effort */ }

            // 2b. Mirror the choice into a cookie. The SERVER
            //     renders the `class` attribute on <html> from it
            //     (see App\Support\Appearance), because Livewire's
            //     `wire:navigate` swap strips the class attribute
            //     off <html> -- the new page is inserted and
            //     style-computed before the class is back, so it
            //     briefly paints in light mode.
            try {
                const secure = window.location.protocol === 'https:' ? '; Secure' : '';
                document.cookie = 'paxianism-appearance=' + value
                    + '; path=/; max-age=31536000; SameSite=Lax' + secure;
            } catch (e) { /* cookies disabled -- best-effort */ }

            // 3. Keep the Flux library's reactive state in sync.
            //
            //    This is the important one. The Flux library
            //    registers `livewire:navigated -> applyAppearance(Flux.appearance)`
            //    and its reactive value starts life as 'system'.
            //    While it is 'system', EVERY page transition makes
            //    Flux clear `localStorage.flux.appearance` and
            //    repaint the page from the OS preference -- which
            //    is why pressing a header link while in light mode
            //    flipped the whole app to dark.
            //
            //    Writing the reactive value makes Flux apply the
            //    user's own choice on the next transition instead
            //    of the system one. It is wrapped in try/catch and
            //    runs last so that a failure here can never stop
            //    the toggle from working.
            try {
                if (window.Flux && typeof window.Flux.appearance !== 'undefined') {
                    window.Flux.appearance = value;
                }
            } catch (e) { /* never let the sync break the toggle */ }
        },
    }"
    @click="toggle()"
    :aria-label="isDark ? @js(__('Switch to light mode')) : @js(__('Switch to dark mode'))"
    :aria-pressed="isDark ? 'true' : 'false'"
    :title="isDark ? @js(__('Light mode')) : @js(__('Dark mode'))"
    {{ $attributes->merge(['class' => 'inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800']) }}
    data-test="appearance-toggle"
>
    {{-- Sun icon: shown in dark mode (click
         goes to light). Hidden in light mode. --}}
    <flux:icon.sun
        variant="mini"
        class="hidden h-4 w-4 dark:block"
    />
    {{-- Moon icon: shown in light mode (click
         goes to dark). Hidden in dark mode. --}}
    <flux:icon.moon
        variant="mini"
        class="block h-4 w-4 dark:hidden"
    />
</button>
