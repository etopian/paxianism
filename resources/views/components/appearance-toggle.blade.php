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
     - This component reads the same localStorage
       key plus the system preference on init to
       populate its isDark flag.
     - The click handler toggles the class on
       html directly and writes the new value
       back to localStorage.flux-appearance.
     - A MutationObserver keeps isDark in sync
       with the actual class on html, so the
       icon and aria attributes stay correct
       even if the OS theme changes out from
       under us.

     The toggle writes to BOTH flux-appearance
     (our key, read by the anti-flicker script)
     AND flux.appearance (the Flux library key,
     read by the Flux appearance script which
     runs after the anti-flicker script). If
     we did not also write to the Flux key, the
     Flux script would fall back to the system
     preference and could override the dark
     class on a light-OS system. --}}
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
