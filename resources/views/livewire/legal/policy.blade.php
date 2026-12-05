{{-- The Privacy Policy (`/privacy`).

     The second half of the agreement the registration form asks
     for. It renders on the LANDING layout, so a visitor who has not
     signed in yet can read it before ticking the checkbox.

     The page is pure content -- there is no state and no action
     behind it. It is a Livewire component only so it takes part in
     the `wire:navigate` transitions and carries its own title.

     The palette is the house one: zinc neutrals with a rose
     accent. --}}

<div class="mx-auto w-full max-w-3xl space-y-8 py-6 sm:py-10" data-test="legal-policy-page">
    {{-- The hero --}}
    <header class="space-y-3" data-test="legal-policy-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('Legal') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="legal-policy-title">
            {{ __('Privacy Policy') }}
        </h1>

        <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="legal-policy-updated">
            {{ __('Last updated: :date', ['date' => '14 December 2026']) }}
        </p>

        <p class="text-lg text-zinc-600 dark:text-zinc-300" data-test="legal-policy-tagline">
            {{ __('What we collect, why we collect it, and what we do with it.') }}
        </p>
    </header>

    {{-- 1. What we collect --}}
    <section class="space-y-4" data-test="legal-policy-collect">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('1. What we collect') }}
        </h2>

        <ul class="space-y-3">
            @foreach ([
                __('Your account: the name, the username, the email address and the password hash you registered with.'),
                __('Your content: the tracks, the artwork, the playlists, the articles, the events and the comments you publish.'),
                __('Your activity: what you listen to, what you like, what you repost and who you follow.'),
                __('The technical bits: your IP address, the browser and the device you use, and the pages you open.'),
            ] as $point)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We do not ask for your date of birth, your address or a payment card to listen to music, and we do not sell anything to third parties.') }}
        </p>
    </section>

    {{-- 2. Cookies --}}
    <section class="space-y-4" data-test="legal-policy-cookies">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('2. Cookies and local storage') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The platform stores a few things in your browser: the session cookie that keeps you signed in, the appearance you picked, and the place in the track you were listening to. They are ours, they are not shared with advertisers, and clearing them only means signing in again or losing your playback position.') }}
        </p>
    </section>

    {{-- 3. Why --}}
    <section class="space-y-4" data-test="legal-policy-usage">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('3. Why we use it') }}
        </h2>

        <ul class="space-y-3">
            @foreach ([
                __('To run the account: signing you in, showing your profile, keeping your playlists and your notifications.'),
                __('To deliver the audio: the stream, the waveform and the 20 second preview are served to your browser on request.'),
                __('To keep the platform safe: rate limits, moderation, the audit trail of what was accepted and when.'),
                __('To understand the site in aggregate: which pages work and which do not.'),
            ] as $point)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('There is no advertising and no behavioural profiling here: the discovery on Paxianism is chronological and curated, not driven by what we think you should listen to next.') }}
        </p>
    </section>

    {{-- 4. Sharing --}}
    <section class="space-y-4" data-test="legal-policy-sharing">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('4. Who else sees it') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Public content is public: anybody can read your public tracks, your public playlists and your public comments, and the embeds we hand out let a site put your track in an iframe. Private content is not — a private track is a 404 for everybody but you.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We share data with the service providers we need to run the platform (hosting, storage, mail delivery, search and moderation) and with the authorities when the law requires it. We do not hand your personal data to advertisers.') }}
        </p>
    </section>

    {{-- 5. Retention --}}
    <section class="space-y-4" data-test="legal-policy-retention">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('5. How long we keep it') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Your content stays as long as you keep it. When you delete an account, we remove the profile and the personal data with it; the records the law asks us to keep — moderation decisions, the acceptance of the Terms, security logs — stay for as long as the law requires.') }}
        </p>
    </section>

    {{-- 6. Security --}}
    <section class="space-y-4" data-test="legal-policy-security">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('6. Security') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Passwords are hashed, sessions are protected, the audio you upload is kept on a private disk and served only through a stream that checks who is asking. Two-factor authentication and passkeys are available for your account. No system is perfect, so if something goes wrong, tell us.') }}
        </p>
    </section>

    {{-- 7. Your rights --}}
    <section class="space-y-4" data-test="legal-policy-rights">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('7. Your rights') }}
        </h2>

        <ul class="space-y-3">
            @foreach ([
                __('See what we hold about you, and get a copy of it.'),
                __('Correct what is wrong.'),
                __('Delete your content, close your account, or withdraw the consent you gave us.'),
                __('Ask us to delete the personal data we hold about you, and to stop using it.'),
            ] as $point)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Write to us and we will answer. You can also change most of what we hold about you yourself, in the settings of your profile.') }}
        </p>
    </section>

    {{-- 8. Children --}}
    <section class="space-y-4" data-test="legal-policy-children">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('8. Children') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The platform is for people who are at least 16. We do not knowingly collect the personal data of children, and if you believe a child has created an account, tell us and we will remove it.') }}
        </p>
    </section>

    {{-- 9. Changes --}}
    <section class="space-y-4" data-test="legal-policy-changes">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('9. Changes to this policy') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We may update this policy. The date at the top of this page says when it last changed, and the moment you accepted it is recorded on your account.') }}
        </p>
    </section>

    {{-- The contact --}}
    <section
        class="space-y-4 rounded-lg border border-zinc-200 bg-zinc-50 p-6 sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
        data-test="legal-policy-contact"
    >
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Questions') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Ask us anything about your data, or read the rest of the agreement.') }}
        </p>

        <div class="flex flex-wrap gap-3 pt-1">
            <a
                href="{{ route('terms.show') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                data-test="legal-policy-terms-link"
            >
                <flux:icon.document-text class="size-4" />
                {{ __('Read the Terms of Service') }}
            </a>
        </div>
    </section>
</div>
