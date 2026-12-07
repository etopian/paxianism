{{-- The public "Add the app" page (`/install`).

     The walkthrough for putting Paxianism on a phone's home
     screen as an app icon. It renders on the LANDING layout, so a
     visitor who has never signed in can read it (see
     `App\Navigation\MainMenu` for the two header entries).

     The page is pure content -- there is no state and no action
     behind it. The palette is the house one: zinc neutrals with a
     rose accent.

     THE ONE INSTRUCTION THAT MATTERS: use Google Chrome. On
     Android it is the browser the steps are written for; on
     iPhone it carries the same "Add to Home screen" action in its
     share sheet. --}}

<div class="mx-auto w-full max-w-3xl space-y-10 py-6 sm:py-10" data-test="install-page">
    {{-- The hero --}}
    <header class="space-y-3" data-test="install-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('Paxianism as an app') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="install-title">
            {{ __('Add Paxianism to your phone') }}
        </h1>

        <p class="text-lg text-zinc-600 dark:text-zinc-300" data-test="install-tagline">
            {{ __('Put Paxianism on your home screen as an app icon — no store, no download, nothing to update by hand.') }}
        </p>
    </header>

    {{-- What you get --}}
    <section class="space-y-4" data-test="install-intro">
        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Paxianism is a progressive web app. Add it to your home screen and it behaves like any app you installed from a store: it gets its own icon, opens in a full screen without browser bars, and it is always one tap away.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Your phone borrows the icon straight from the site — the same mark you see in the browser tab — so it always matches the app.') }}
        </p>
    </section>

    {{-- THE recommendation: Google Chrome --}}
    <section class="space-y-4" data-test="install-chrome">
        <x-section-heading icon="globe-alt">
            {{ __('Use Google Chrome') }}
        </x-section-heading>

        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <p class="text-base font-semibold text-zinc-900 dark:text-zinc-100">
                {{ __('We recommend Google Chrome on every phone — Android AND iPhone.') }}
            </p>
            <p class="mt-2 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                {{ __('Chrome carries the "Add to Home screen" action right in its menu on both platforms, and the steps are identical on every phone. The steps below are written for Chrome; another browser may hide the option under a different name or leave it out entirely.') }}
            </p>
            <p class="mt-3">
                <a
                    href="https://www.google.com/chrome/"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 text-sm font-medium text-rose-600 underline decoration-rose-300 underline-offset-2 hover:decoration-rose-500 dark:text-rose-400 dark:decoration-rose-600 dark:hover:decoration-rose-400"
                    data-test="install-chrome-download"
                >
                    <flux:icon.arrow-down-tray class="h-4 w-4" />
                    {{ __('Get Google Chrome — it’s free') }}
                </a>
            </p>
        </div>
    </section>

    {{-- Android --}}
    <section class="space-y-4" data-test="install-android">
        <x-section-heading icon="device-phone-mobile">
            {{ __('On Android') }}
        </x-section-heading>

        <ol class="space-y-3" data-test="install-android-steps">
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">1</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Open Google Chrome on your Android phone.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">2</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Go to this site and sign in, the way you normally would.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">3</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Tap the three-dot menu') }}
                    <flux:icon.ellipsis-vertical class="inline h-4 w-4 align-text-bottom text-zinc-500 dark:text-zinc-400" />
                    {{ __('at the top right of Chrome.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">4</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Tap “Add to Home screen”. On some versions of Chrome the entry is called “Install app” — it is the same action.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">5</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Confirm with “Add” (or “Install”). Chrome places the Paxianism icon on your home screen.') }}
                </p>
            </li>
        </ol>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('From now on, tap the icon to open Paxianism full screen — exactly like an installed app.') }}
        </p>
    </section>

    {{-- iPhone --}}
    <section class="space-y-4" data-test="install-iphone">
        <x-section-heading icon="arrow-up-on-square">
            {{ __('On iPhone') }}
        </x-section-heading>

        <ol class="space-y-3" data-test="install-iphone-steps">
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">1</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Install Google Chrome from the App Store — it is free — and open it.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">2</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Go to this site and sign in, the way you normally would.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">3</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Tap the Share button') }}
                    <flux:icon.arrow-up-on-square class="inline h-4 w-4 align-text-bottom text-zinc-500 dark:text-zinc-400" />
                    {{ __('— the square with the arrow pointing up — in the toolbar at the bottom.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">4</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Scroll down the share sheet and tap “Add to Home Screen”.') }}
                </p>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">5</span>
                <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ __('Give the shortcut a name if you like, then tap “Add” in the top corner.') }}
                </p>
            </li>
        </ol>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The icon lands on your home screen, and Paxianism opens full screen from it — exactly like an installed app.') }}
        </p>
    </section>

    {{-- The app icons --}}
    <section class="space-y-4" data-test="install-icons">
        <x-section-heading icon="sparkles">
            {{ __('The app icons') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('These are the icons your phone will use — the iPhone picks up the Apple touch icon, Android and Chrome take the PWA icon set:') }}
        </p>

        <div class="grid grid-cols-2 gap-4 sm:max-w-md">
            <div
                class="flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900"
                data-test="install-icon-iphone"
            >
                <img src="/apple-touch-icon.png" alt="{{ __('Paxianism app icon for iPhone') }}" class="h-16 w-16 rounded-xl">
                <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('iPhone & iPad') }}</p>
            </div>
            <div
                class="flex flex-col items-center gap-2 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900"
                data-test="install-icon-android"
            >
                <img src="/android-chrome-192x192.png" alt="{{ __('Paxianism app icon for Android') }}" class="h-16 w-16 rounded-xl">
                <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Android & Chrome') }}</p>
            </div>
        </div>
    </section>

    {{-- Troubleshooting --}}
    <section class="space-y-4" data-test="install-troubleshooting">
        <x-section-heading icon="question-mark-circle">
            {{ __('Don’t see “Add to Home screen”?') }}
        </x-section-heading>

        <ul class="space-y-2 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            <li class="flex gap-2">
                <flux:icon.check-circle class="mt-1 h-4 w-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                {{ __('Make sure you are browsing with Google Chrome — the steps above are written for it.') }}
            </li>
            <li class="flex gap-2">
                <flux:icon.check-circle class="mt-1 h-4 w-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                {{ __('Update Chrome in the Play Store or the App Store — older versions hide the option.') }}
            </li>
            <li class="flex gap-2">
                <flux:icon.check-circle class="mt-1 h-4 w-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                {{ __('Open the site in a normal tab first, then add it — the action is missing from preview windows.') }}
            </li>
        </ul>
    </section>

    {{-- The call to action --}}
    <section class="rounded-xl bg-gradient-to-r from-violet-900 via-violet-800 to-rose-900 p-6 text-center" data-test="install-cta">
        <p class="text-base font-medium text-white" data-test="install-cta-text">
            {{ __('Ready? Open Paxianism on your phone, then follow the steps above.') }}
        </p>

        <a
            href="{{ route('home') }}"
            class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-white px-5 py-2 text-sm font-semibold text-zinc-900 hover:bg-zinc-100"
            data-test="install-open"
        >
            <flux:icon.arrow-right class="h-4 w-4" />
            {{ __('Open Paxianism now') }}
        </a>
    </section>
</div>
