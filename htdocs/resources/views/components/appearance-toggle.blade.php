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
     x-model="$flux.appearance").

     The scope itself lives in
     resources/js/appearance-toggle.js (the
     `appearanceToggle` Alpine data factory),
     NOT in an inline `x-data` object: with
     `livewire.csp_safe` on, Livewire ships the
     CSP-safe build of Alpine, whose expression
     parser cannot evaluate a function body --
     an inline object with methods is a parse
     error there and the button stops working. --}}
<button
    type="button"
    x-data="appearanceToggle"
    x-on:click="toggle()"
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
