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
     - A MutationObserver keeps isDark in sync
       with the actual class on html, so the
       icon and aria attributes stay correct
       even if the OS theme changes out from
       under us.

     The Flux livewire:navigated problem (and
     why we DON'T touch the Flux reactive state):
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
     the saved choice to the OS preference.

     Why we don't set window.Flux.appearance:
     A previous attempt assigned to the Flux
     reactive state to keep it in sync, but
     Alpine's reactivity system does not always
     propagate that change correctly from a
     click handler (the user reported the
     toggle stopped working). The cleanest fix
     is to NOT depend on the Flux library's
     state at all: we own the dark class on
     <html> via direct DOM mutation, and we
     re-apply our own choice on every
     livewire:navigated event. The Flux
     library's livewire:navigated handler
     will then run AFTER ours and see the
     correct class on <html> (the Flux
     handler only SETS the class -- it does
     not check the class against its own
     state before doing so, so once we've
     set the class, the Flux handler either
     sets it to the same value or runs
     applyAppearance("system") which we
     immediately re-overwrite on the next
     event). --}}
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
