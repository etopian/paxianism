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
          library key, read by @fluxAppearance on
          next full page load).
       3. Updates the Flux reactive state
          (window.Flux.appearance) so the Flux
          library's own livewire:navigated
          handler reads the correct value on
          SPA-style page transitions and does
          NOT fall back to the system preference.
     - A MutationObserver keeps isDark in sync
       with the actual class on html, so the
       icon and aria attributes stay correct
       even if the OS theme changes out from
       under us.

     The Flux livewire:navigated handler bug:
     The Flux library's compiled JS registers
     document.addEventListener("livewire:
     navigated", () => t(e.appearance)) inside
     its alpine:init block. If window.Flux
     .appearance is "system" (the default when
     localStorage.flux.appearance is null),
     t() calls applyAppearance("system") which
     CLEARS localStorage.flux.appearance and
     uses prefers-color-scheme. Without step 3
     above, every wire:navigate transition
     would reset the saved choice to the OS
     preference, breaking persistence across
     navigation. --}}
<button
    type="button"
    x-data="{
        isDark: document.documentElement.classList.contains('dark'),
        init() {
            new MutationObserver(() => {
                this.isDark = document.documentElement.classList.contains('dark');
            }).observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        },
        toggle() {
            const html = document.documentElement;
            html.classList.toggle('dark');
            const nextIsDark = html.classList.contains('dark');
            try {
                localStorage.setItem('flux-appearance', nextIsDark ? 'dark' : 'light');
                localStorage.setItem('flux.appearance', nextIsDark ? 'dark' : 'light');
            } catch (e) { /* private mode / quota -- best-effort */ }
            // CRITICAL: keep the Flux library's
            // reactive state in sync. Without
            // this, the Flux library's
            // livewire:navigated handler reads
            // a stale "system" value, calls
            // applyAppearance("system"), which
            // CLEARS localStorage.flux.appearance
            // and sets the class from the OS
            // preference -- overriding the
            // user's saved choice on the next
            // page transition.
            //
            // The `$flux` magic is registered
            // by the Flux library on
            // alpine:init, so it's always
            // available inside click handlers.
            if (this.$flux) {
                this.$flux.appearance = nextIsDark ? 'dark' : 'light';
            }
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
