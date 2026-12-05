{{-- The Terms of Service (`/terms`).

     The document the registration form makes the new account holder
     accept. It renders on the LANDING layout, so a visitor who has
     not signed in yet can read it before ticking the checkbox.

     The page is pure content -- there is no state and no action
     behind it. It is a Livewire component only so it takes part in
     the `wire:navigate` transitions and carries its own title.

     The palette is the house one: zinc neutrals with a rose
     accent. --}}

<div class="mx-auto w-full max-w-3xl space-y-8 py-6 sm:py-10" data-test="legal-terms-page">
    {{-- The hero --}}
    <header class="space-y-3" data-test="legal-terms-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('Legal') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="legal-terms-title">
            {{ __('Terms of Service') }}
        </h1>

        <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="legal-terms-updated">
            {{ __('Last updated: :date', ['date' => '14 December 2026']) }}
        </p>

        <p class="text-lg text-zinc-600 dark:text-zinc-300" data-test="legal-terms-tagline">
            {{ __('The rules of the platform — read them before you join.') }}
        </p>
    </header>

    {{-- 1. The agreement --}}
    <section class="space-y-4" data-test="legal-terms-agreement">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('1. The agreement') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('These Terms of Service ("the Terms") are the agreement between you and Paxianism ("we", "us") about your use of the platform. By creating an account, ticking the agreement checkbox on the registration form or using the platform in any other way, you accept these Terms.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('If you do not accept the Terms, do not create an account. If you are accepting the Terms on behalf of an organisation, you confirm that you have the authority to bind that organisation.') }}
        </p>
    </section>

    {{-- 2. The account --}}
    <section class="space-y-4" data-test="legal-terms-account">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('2. Your account') }}
        </h2>

        <ul class="space-y-3">
            @foreach ([
                __('You must be at least 16 years old to create an account.'),
                __('You are responsible for what happens under your account, including keeping your password to yourself.'),
                __('You must give us accurate information and keep it up to date.'),
                __('One person or organisation per account. Accounts are not transferable, and access may be sold or transferred with an artist’s catalogue.'),
                __('You are responsible for every upload made through your account, including the personas that act on your behalf.'),
            ] as $point)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- 3. The content --}}
    <section class="space-y-4" data-test="legal-terms-content">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('3. Your content') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('You keep every right you already had in the music, the artwork, the writing and the recordings you upload. You grant us the licence we need to host, copy, transmit, display and make that content available on the platform — including to the people who listen to it, in the embeds we hand out and in the playlists we build.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('That licence is non-exclusive and royalty-free, and it ends when you delete the content — except for the copies we have already made, or that we have to keep for the law.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('You promise that the content is yours to upload: that you hold every right it needs, that it does not infringe anybody else, and that it is not illegal where you upload it.') }}
        </p>
    </section>

    {{-- 4. What we accept --}}
    <section class="space-y-4" data-test="legal-terms-acceptable-use">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('4. Acceptable use') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The platform exists for music that lifts people up. Content that is unlawful, that harasses people, that infringes somebody else’s rights, that is deceptive, or that is uploaded to impersonate or to harass anybody is not welcome here.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('You may not scrape, overload, bypass the limits of the service, resell access to it, or use it to build a competing service without our written permission.') }}
        </p>
    </section>

    {{-- 5. Moderation --}}
    <section class="space-y-4" data-test="legal-terms-moderation">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('5. Moderation and removal') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We may remove content, suspend accounts or block personas that break these Terms, that break the law, or that put the platform or another person at risk. Where we can, we tell you why and we give you a way to appeal.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('You can remove your own content and close your account at any time. Some records — invoices, moderation decisions, the fact that you accepted these Terms — we keep for as long as the law requires.') }}
        </p>
    </section>

    {{-- 6. Availability --}}
    <section class="space-y-4" data-test="legal-terms-availability">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('6. Availability and changes') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We aim to keep the platform running, but we do not promise that it will be available all the time, that every upload will be processed immediately, or that a feature will stay exactly as it is today. We may change or withdraw any part of the service.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We may update these Terms. The date at the top of this page says when the last change happened, and the moment you accepted them is recorded on your account.') }}
        </p>
    </section>

    {{-- 7. Liability --}}
    <section class="space-y-4" data-test="legal-terms-liability">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('7. Liability') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The service is provided "as is". To the fullest extent the law allows, we are not responsible for indirect or consequential loss, and our total liability for anything to do with the platform is limited to the larger of the amount you paid us in the last twelve months, or fifty US dollars.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Nothing in these Terms takes away rights you have under the mandatory law of your country, or limits our liability for death or personal injury caused by our negligence, or for fraud.') }}
        </p>
    </section>

    {{-- 8. The law --}}
    <section class="space-y-4" data-test="legal-terms-law">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('8. Governing law') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('These Terms are governed by the laws that apply where we are based, and the courts there have jurisdiction over a dispute. If you live somewhere else, you keep the protection of the consumer law of your own country.') }}
        </p>
    </section>

    {{-- The contact --}}
    <section
        class="space-y-4 rounded-lg border border-zinc-200 bg-zinc-50 p-6 sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
        data-test="legal-terms-contact"
    >
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Questions') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Something in these Terms unclear, or a right you think we got wrong? Write to us and we will read it.') }}
        </p>

        <div class="flex flex-wrap gap-3 pt-1">
            <a
                href="{{ route('policy.show') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                data-test="legal-terms-policy-link"
            >
                <flux:icon.shield-check class="size-4" />
                {{ __('Read the Privacy Policy') }}
            </a>
        </div>
    </section>
</div>
