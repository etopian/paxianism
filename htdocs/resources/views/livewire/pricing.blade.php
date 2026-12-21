{{-- The public "Pricing" page (`/pricing`).

     The plans of the platform in the shape of a Castos-style
     pricing sheet: a hero, a monthly/annual billing toggle, one
     card per plan, an "included in every plan" grid, a
     side-by-side comparison table, an FAQ and a final CTA banner.

     THE PLANS ARE ALLOWANCES, NOT FEATURES: a plan buys audio
     hours and personas, nothing else is gated (see
     `App\Livewire\Pricing`, where the numbers live and where the
     "keep the copy in step with the code defaults" rule is
     written down).

     CSP-safe Alpine: the ONLY scope on the page is the billing
     toggle -- `x-data="{ yearly: false }"`, an object literal
     with one boolean. Every handler is a SINGLE assignment
     (`yearly = true` / `yearly = false`) and every binding is a
     ternary -- the only shapes the expression parser of the
     CSP-safe build understands. No methods, no `JSON`, no
     browser globals. Both prices of a paid plan are ALWAYS in
     the DOM; the toggle moves the emphasis (`opacity`), so the
     page renders complete even before Alpine boots.

     The palette is the house one: zinc neutrals with a rose
     accent; the CTA banner wears the front-page hero's
     violet-to-rose gradient. Icons use the PROP form
     (`<flux:icon :icon="...">`), never a dynamic component name. --}}

<div class="mx-auto w-full max-w-5xl space-y-16 py-6 sm:py-10" data-test="pricing-page">
    {{-- The hero --}}
    <header class="mx-auto max-w-3xl space-y-4 text-center" data-test="pricing-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('Simple, honest pricing') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="pricing-title">
            {{ __('Plans for musicians of every stage and size') }}
        </h1>

        <p class="mx-auto max-w-2xl text-lg text-zinc-600 dark:text-zinc-300" data-test="pricing-tagline">
            {{ __('Listening is free forever and every artist starts free. Paid plans simply add room — more hours of audio, more personas — while the whole platform stays yours: every feature, every page, every listener.') }}
        </p>

        <p
            class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1 text-xs font-medium text-zinc-500 dark:text-zinc-400"
            data-test="pricing-proof"
        >
            <span class="inline-flex items-center gap-1.5">
                <flux:icon.shield-check class="size-4 text-rose-500" />
                {{ __('No algorithms') }}
            </span>
            <span class="inline-flex items-center gap-1.5">
                <flux:icon.heart class="size-4 text-rose-500" />
                {{ __('No ads') }}
            </span>
            <span class="inline-flex items-center gap-1.5">
                <flux:icon.lock-closed class="size-4 text-rose-500" />
                {{ __('Your catalogue, your rights') }}
            </span>
        </p>
    </header>

    {{-- The billing toggle + the plan cards. The `x-data` scope
         covers both: the toggle writes `yearly`, the cards read
         it to move the price emphasis. --}}
    <section
        class="space-y-8"
        x-data="{ yearly: false }"
        data-test="pricing-plans"
    >
        <div
            class="flex flex-wrap items-center justify-center gap-2"
            data-test="pricing-toggle"
        >
            <button
                type="button"
                x-on:click="yearly = false"
                :aria-pressed="yearly ? 'false' : 'true'"
                class="inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                :class="yearly ? 'border border-zinc-300 text-zinc-600 dark:border-zinc-600 dark:text-zinc-300' : 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900'"
                data-test="pricing-toggle-monthly"
            >
                <flux:icon.calendar class="size-4" />
                {{ __('Paid monthly') }}
            </button>

            <button
                type="button"
                x-on:click="yearly = true"
                :aria-pressed="yearly ? 'true' : 'false'"
                class="inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                :class="yearly ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'border border-zinc-300 text-zinc-600 dark:border-zinc-600 dark:text-zinc-300'"
                data-test="pricing-toggle-annually"
            >
                <flux:icon.calendar-days class="size-4" />
                {{ __('Paid annually') }}
                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-600 dark:bg-rose-950 dark:text-rose-400">
                    {{ __('2 months free') }}
                </span>
            </button>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-3">
            @foreach ($plans as $plan)
                <article
                    class="relative flex flex-col rounded-2xl border bg-white p-6 shadow-sm dark:bg-zinc-900 {{ ($plan['popular'] ?? false) ? 'border-rose-500 ring-2 ring-rose-500/40 dark:border-rose-500' : 'border-zinc-200 dark:border-zinc-700' }}"
                    data-test="pricing-plan-{{ $plan['key'] }}"
                >
                    @if ($plan['popular'] ?? false)
                        <span
                            class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-rose-500 px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-white"
                            data-test="pricing-plan-popular-badge"
                        >
                            {{ __('Most popular') }}
                        </span>
                    @endif

                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400">
                            <flux:icon :icon="$plan['icon']" class="size-5" />
                        </span>
                        <h3 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $plan['name'] }}
                        </h3>
                    </div>

                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300">
                        {{ $plan['tagline'] }}
                    </p>

                    {{-- The price. A paid plan shows BOTH figures
                         (the Castos sheet does the same); the
                         toggle only moves the emphasis, so the
                         page is complete before Alpine boots. --}}
                    <div class="mt-5 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                        @if ($plan['monthly'] === null)
                            <p class="flex items-baseline gap-1.5 text-4xl font-bold tracking-tight text-zinc-900 dark:text-zinc-50" data-test="pricing-plan-{{ $plan['key'] }}-price">
                                {{ __('Free') }}
                                <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">
                                    {{ __('forever') }}
                                </span>
                            </p>
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('The plan every account starts on.') }}
                            </p>
                        @else
                            <div class="flex items-baseline gap-1">
                                @if ($plan['from'] ?? false)
                                    <span class="mr-1 text-sm font-medium text-zinc-500 dark:text-zinc-400">{{ __('From') }}</span>
                                @endif
                                <span
                                    class="text-4xl font-bold tracking-tight text-zinc-900 transition dark:text-zinc-50"
                                    :class="yearly ? 'opacity-40' : ''"
                                    data-test="pricing-plan-{{ $plan['key'] }}-price-monthly"
                                >
                                    ${{ $plan['monthly'] }}
                                </span>
                                <span
                                    class="text-sm font-medium text-zinc-500 transition dark:text-zinc-400"
                                    :class="yearly ? 'opacity-40' : ''"
                                >
                                    / {{ __('month') }}
                                </span>
                            </div>
                            <div class="mt-1.5 flex items-baseline gap-1">
                                <span
                                    class="text-base font-semibold text-zinc-900 transition dark:text-zinc-50"
                                    :class="yearly ? '' : 'opacity-40'"
                                    data-test="pricing-plan-{{ $plan['key'] }}-price-yearly"
                                >
                                    ${{ $plan['yearly'] }}
                                </span>
                                <span
                                    class="text-xs text-zinc-500 transition dark:text-zinc-400"
                                    :class="yearly ? '' : 'opacity-40'"
                                >
                                    {{ __('billed yearly — 2 months free') }}
                                </span>
                            </div>
                        @endif

                        @if ($plan['cta_mailto'] !== null)
                            {{-- No checkout flow yet: a paid
                                 allowance is granted by the
                                 administrators, so the top tier
                                 honestly asks for a letter. --}}
                            <a
                                href="mailto:{{ $plan['cta_mailto'] }}?subject={{ rawurlencode('Label plan') }}"
                                class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 transition hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-100 dark:hover:bg-zinc-800"
                                data-test="pricing-plan-{{ $plan['key'] }}-cta"
                            >
                                <flux:icon.paper-airplane class="size-4" />
                                {{ $plan['cta'] }}
                            </a>
                        @else
                            <a
                                href="{{ route($plan['cta_route']) }}"
                                wire:navigate
                                class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-md px-4 py-2 text-sm font-semibold text-white transition {{ ($plan['popular'] ?? false) ? 'bg-rose-500 hover:bg-rose-600' : 'bg-zinc-900 hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200' }}"
                                data-test="pricing-plan-{{ $plan['key'] }}-cta"
                            >
                                <flux:icon.user-plus class="size-4" />
                                {{ $plan['cta'] }}
                            </a>
                        @endif

                        <p class="mt-2 text-center text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $plan['cta_note'] }}
                        </p>
                    </div>

                    <ul class="mt-5 space-y-2.5 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                        @foreach ($plan['features'] as $feature)
                            <li class="flex items-start gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                                @if (str_ends_with($feature, ':'))
                                    {{-- The "Everything in X, plus:"
                                         lead line -- it is a label,
                                         not a claim, so no
                                         checkmark in front of it. --}}
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $feature }}</span>
                                @else
                                    <flux:icon.check class="mt-0.5 size-4 shrink-0 text-rose-500" />
                                    <span>{{ $feature }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>

        <p class="text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="pricing-all-plans-note">
            {{ __('Every plan includes unlimited listeners, unlimited plays and the whole platform — listening is free on all of them, forever.') }}
        </p>
    </section>

    {{-- Included in every plan --}}
    <section class="space-y-6" data-test="pricing-included-section">
        <x-section-heading icon="check-badge">{{ __('Included in every plan') }}</x-section-heading>

        <p class="-mt-2 text-sm text-zinc-600 dark:text-zinc-300">
            {{ __('Every :site plan ships with these essentials — no upsell required.', ['site' => config('app.name', 'Paxianism')]) }}
        </p>

        <div class="grid gap-x-8 gap-y-8 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($included as $item)
                <div class="space-y-2" data-test="pricing-included-item">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400">
                        <flux:icon :icon="$item['icon']" class="size-5" />
                    </span>
                    <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $item['title'] }}</h3>
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $item['copy'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- The comparison table --}}
    <section class="space-y-6" data-test="pricing-compare-section">
        <x-section-heading icon="table-cells">{{ __('Full feature details') }}</x-section-heading>

        <p class="-mt-2 text-sm text-zinc-600 dark:text-zinc-300">
            {{ __('Compare every allowance and feature, side by side.') }}
        </p>

        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="pricing-compare">
            <table class="w-full min-w-[36rem] border-collapse text-sm">
                <thead>
                    <tr class="bg-zinc-50 dark:bg-zinc-800/60">
                        <th scope="col" class="px-4 py-3 text-left font-semibold text-zinc-900 dark:text-zinc-100">{{ __('Feature') }}</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold text-zinc-900 dark:text-zinc-100">{{ __('Artist') }}</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold text-rose-600 dark:text-rose-400">{{ __('Studio') }}</th>
                        <th scope="col" class="px-4 py-3 text-center font-semibold text-zinc-900 dark:text-zinc-100">{{ __('Label') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    <tr>
                        <th colspan="4" scope="colgroup" class="bg-zinc-50 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                            {{ __('Listen') }}
                        </th>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Unlimited streaming, likes and reposts') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Playlists, albums and the listening queue') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Follow artists and hear about new releases') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Communities, articles and events') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>

                    <tr>
                        <th colspan="4" scope="colgroup" class="bg-zinc-50 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                            {{ __('Publish') }}
                        </th>
                    </tr>
                    <tr data-test="pricing-compare-row-storage">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Audio storage') }}</th>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('3 hours') }}</td>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('20 hours') }}</td>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('Unlimited') }}</td>
                    </tr>
                    <tr data-test="pricing-compare-row-personas">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Public personas') }}</th>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('5') }}</td>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('25') }}</td>
                        <td class="px-4 py-2.5 text-center font-medium text-zinc-700 dark:text-zinc-200">{{ __('Unlimited') }}</td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Uploads with waveforms, tags and metadata') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Scheduled releases') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Lyrics, comments and track statistics') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>

                    <tr>
                        <th colspan="4" scope="colgroup" class="bg-zinc-50 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                            {{ __('Grow') }}
                        </th>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Audience statistics by country and source') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Consideration for the human-curated front page') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Recommendation algorithms') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.minus class="mx-auto size-4 text-zinc-300 dark:text-zinc-600" /><span class="sr-only">{{ __('Not included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.minus class="mx-auto size-4 text-zinc-300 dark:text-zinc-600" /><span class="sr-only">{{ __('Not included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.minus class="mx-auto size-4 text-zinc-300 dark:text-zinc-600" /><span class="sr-only">{{ __('Not included') }}</span></td>
                    </tr>

                    <tr>
                        <th colspan="4" scope="colgroup" class="bg-zinc-50 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                            {{ __('Support') }}
                        </th>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Community-powered help') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                    <tr data-test="pricing-compare-row">
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-zinc-700 dark:text-zinc-200">{{ __('Personal assistance from the team') }}</th>
                        <td class="px-4 py-2.5 text-center"><flux:icon.minus class="mx-auto size-4 text-zinc-300 dark:text-zinc-600" /><span class="sr-only">{{ __('Not included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.minus class="mx-auto size-4 text-zinc-300 dark:text-zinc-600" /><span class="sr-only">{{ __('Not included') }}</span></td>
                        <td class="px-4 py-2.5 text-center"><flux:icon.check class="mx-auto size-4 text-rose-500" /><span class="sr-only">{{ __('Included') }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-xs text-zinc-500 dark:text-zinc-400" data-test="pricing-compare-footnote">
            {{ __('Recommendation algorithms are not on any plan — and never will be. Discovery here is human curation, as promised in') }}
            <a href="{{ route('about') }}" wire:navigate class="font-medium text-rose-600 hover:underline dark:text-rose-400">{{ __('our mission') }}</a>.
        </p>
    </section>

    {{-- The FAQ --}}
    <section class="space-y-6" data-test="pricing-faq-section">
        <x-section-heading icon="question-mark-circle">{{ __('Questions, answered') }}</x-section-heading>

        <p class="-mt-2 text-sm text-zinc-600 dark:text-zinc-300">
            {{ __('Can\'t find the answer you are looking for? Write to us at') }}
            <a href="mailto:{{ \App\Livewire\Pricing::SUPPORT_EMAIL }}" class="font-medium text-rose-600 hover:underline dark:text-rose-400">{{ \App\Livewire\Pricing::SUPPORT_EMAIL }}</a>.
        </p>

        <div class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700" data-test="pricing-faq">
            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('Is listening really free?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('Yes — listening costs nothing and always will. Stream, like, repost, follow, queue and build playlists without ever being asked to pay. The plans exist for the people uploading music: they buy room for audio.') }}
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('What counts against my storage allowance?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('The audio you upload: a plan\'s hours are the total playtime of your tracks. Covers, waveforms, lyrics, images and everything else on your pages do not count towards it.') }}
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('What happens when I reach my limit?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('New uploads pause — your published tracks stay live and keep playing. Delete a track or replace its audio to make room, or ask us to move you up a plan.') }}
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('What is a persona?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('A public identity of your account — a band, an alias, a project. Each one has its own page, its own followers and its own catalogue. A free account owns up to 5, Studio raises that to 25, and Label is unlimited.') }}
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('Can I change plans later?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('Any time. Allowances are adjusted by the administrators — write to us and tell us what you need. Your tracks, followers and statistics are untouched by a change of plan.') }}
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('Do you use recommendation algorithms?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('Never. Discovery here is human curation: chronological releases, artist recommendations, community playlists and editorial selections. The promise is written down on our About page.') }}
                    <a href="{{ route('about') }}" wire:navigate class="font-medium text-rose-600 hover:underline dark:text-rose-400">{{ __('Read our mission') }}</a>.
                </p>
            </details>

            <details class="group px-4 py-3" data-test="pricing-faq-item">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden dark:text-zinc-100">
                    {{ __('How do I get the Label plan?') }}
                    <flux:icon.chevron-down class="size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ __('Write to us at') }}
                    <a href="mailto:{{ \App\Livewire\Pricing::SUPPORT_EMAIL }}?subject={{ rawurlencode('Label plan') }}" class="font-medium text-rose-600 hover:underline dark:text-rose-400">{{ \App\Livewire\Pricing::SUPPORT_EMAIL }}</a>
                    {{ __('— we set the allowances with you and invoice the way your organisation needs.') }}
                </p>
            </details>
        </div>
    </section>

    {{-- The final CTA --}}
    <section class="overflow-hidden rounded-2xl bg-gradient-to-br from-violet-900 via-violet-800 to-rose-900 px-6 py-10 text-center sm:px-12" data-test="pricing-cta">
        <h2 class="text-2xl font-bold tracking-tight text-white sm:text-3xl" data-test="pricing-cta-title">
            {{ __('Start free. Keep your rights. Grow when you are ready.') }}
        </h2>

        <p class="mx-auto mt-3 max-w-xl text-sm text-violet-100 sm:text-base" data-test="pricing-cta-copy">
            {{ __('Every account starts on the Artist plan — three hours of audio, five personas, unlimited listeners. Move up only when your catalogue asks for it.') }}
        </p>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            @guest
                <a
                    href="{{ route('register') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-semibold text-zinc-900 shadow-sm transition hover:bg-zinc-100"
                    data-test="pricing-cta-register"
                >
                    <flux:icon.user-plus class="size-4" />
                    {{ __('Create your account') }}
                </a>

                <a
                    href="{{ route('login') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md border border-white/40 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/10"
                    data-test="pricing-cta-login"
                >
                    <flux:icon.arrow-right-start-on-rectangle class="size-4" />
                    {{ __('Log in') }}
                </a>
            @else
                <a
                    href="{{ route('tracks.upload') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-semibold text-zinc-900 shadow-sm transition hover:bg-zinc-100"
                    data-test="pricing-cta-upload"
                >
                    <flux:icon.arrow-up-tray class="size-4" />
                    {{ __('Upload a track') }}
                </a>
            @endguest
        </div>
    </section>
</div>
