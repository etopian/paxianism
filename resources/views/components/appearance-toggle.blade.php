{{-- Dark / light mode toggle button.

     This partial is rendered in BOTH the landing
     header AND the in-app header (dashboard,
     library, etc.) so a user can switch mode from
     any page -- the in-app pages used to ship
     with the `dark` class hardcoded on <html>
     and no toggle, so the user's choice made on
     the landing page was the only one they ever
     had.

     The click handler is a direct DOM mutation
     (`classList.toggle('dark')` on
     `document.documentElement`) plus a
     `localStorage.setItem('flux.appearance', ...)`
     write. The Flux reactive routing was tried
     first but its Alpine effect did not fire
     reliably from a click handler. The
     localStorage key matches what the inline
     `@fluxAppearance` script in
     `resources/views/partials/head.blade.php`
     reads on the next page load to restore the
     choice.

     The aria attributes and the `:title`
     tooltip are bound to a local `isDark` flag
     that the `init()` MutationObserver keeps in
     sync with the actual class on <html> -- so
     they always reflect the real current state,
     even if the system preference changes the
     class out from under us (e.g. a user with
     `appearance = system` flipping their OS
     theme at sundown). --}}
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
