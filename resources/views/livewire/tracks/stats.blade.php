<div class="mx-auto w-full max-w-[1240px] space-y-6">
    {{-- The header: the track, the artist and the window of the report. --}}
    <header class="flex flex-wrap items-baseline justify-between gap-3">
        <div class="min-w-0">
            <h1 class="truncate text-2xl font-semibold">{{ $this->track->title }}</h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('The audience of') }}
                <a
                    href="{{ route('tracks.show', ['persona' => $this->persona->slug, 'track' => $this->track->slug]) }}"
                    wire:navigate
                    class="font-medium text-zinc-700 hover:underline dark:text-zinc-200"
                >
                    {{ $this->persona->name }}
                </a>
                &middot;
                {{ __('the last :days days', ['days' => $this->window()]) }}
            </p>
        </div>

        {{-- The window: a public property, so the value is clamped on
             the server (only the windows on offer are accepted). A
             select and not a row of buttons: a button would need an
             icon, and an icon says nothing about a number of days. --}}
        <div class="flex items-center gap-2">
            <label for="stats-window" class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('The window') }}</label>
            <flux:select id="stats-window" wire:model.live="days" data-test="stats-window">
                @foreach (\App\Livewire\Tracks\Stats::WINDOWS as $window)
                    <option value="{{ $window }}">{{ __(':days days', ['days' => $window]) }}</option>
                @endforeach
            </flux:select>
        </div>
    </header>

    {{-- The lifetime totals. --}}
    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ([
            ['label' => __('Plays'), 'value' => $this->totals['plays'], 'test' => 'stats-plays'],
            ['label' => __('Listeners'), 'value' => $this->totals['listeners'], 'test' => 'stats-listeners'],
            ['label' => __('Likes'), 'value' => $this->totals['likes'], 'test' => 'stats-likes'],
            ['label' => __('Reposts'), 'value' => $this->totals['reposts'], 'test' => 'stats-reposts'],
            ['label' => __('Comments'), 'value' => $this->totals['comments'], 'test' => 'stats-comments'],
        ] as $stat)
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800" data-test="{{ $stat['test'] }}">
                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $stat['label'] }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($stat['value']) }}</dd>
            </div>
        @endforeach
    </section>

    {{-- The plays of the window, and the window's own totals. --}}
    <section class="space-y-3">
        <x-section-heading icon="chart-bar">
            {{ __('The plays of the window') }}
            <span class="text-zinc-300">
                &middot; {{ number_format($this->windowTotals['plays']) }}
                {{ __('plays') }},
                {{ number_format($this->windowTotals['listeners']) }}
                {{ __('listeners') }}
            </span>
        </x-section-heading>

        @php
            $series = $this->series;
            $peak = $series === [] ? 0 : max($series);
        @endphp

        @if ($peak > 0)
            <div
                class="flex h-32 items-end gap-0.5 rounded-lg border border-zinc-200 p-3 dark:border-zinc-800"
                role="img"
                aria-label="{{ __('The plays per day. The busiest day had :plays plays.', ['plays' => $peak]) }}"
                data-test="stats-chart"
            >
                @foreach ($series as $date => $count)
                    <div
                        class="min-w-0 flex-1 rounded-t bg-rose-500/80"
                        style="height: {{ $count > 0 ? max(2, round($count / $peak * 100)) : 1 }}%"
                        title="{{ \Illuminate\Support\Carbon::parse($date)->format('j M Y') }}: {{ $count }} {{ __('plays') }}"
                    ></div>
                @endforeach
            </div>
        @else
            <p class="rounded-lg border border-zinc-200 p-4 text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400" data-test="stats-chart-empty">
                {{ __('No plays in this window yet.') }}
            </p>
        @endif
    </section>

    {{-- The map and the countries. --}}
    <section class="space-y-3">
        <x-section-heading icon="globe-alt">
            {{ __('Where the listeners are') }}
        </x-section-heading>

        <div class="grid gap-4 lg:grid-cols-2">
            @if ($this->map !== '')
                <div class="overflow-hidden rounded-lg border border-zinc-200 p-2 dark:border-zinc-800" data-test="stats-map">
                    {!! $this->map !!}
                </div>
            @endif

            <div class="space-y-2">
                @forelse ($this->countries as $country)
                    <div class="flex items-center justify-between gap-3 text-sm" data-test="stats-country">
                        <span class="min-w-0 truncate">{{ $country['name'] }}</span>
                        <span class="shrink-0 font-medium tabular-nums">{{ number_format($country['plays']) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="stats-countries-empty">
                        {{ __('No plays from a known country yet.') }}
                    </p>
                @endforelse
            </div>
        </div>

        <p class="text-xs text-zinc-400 dark:text-zinc-500">
            {{ __('The country comes from the listener’s address; the address itself is never stored.') }}
        </p>
    </section>

    {{-- Where the plays came from. --}}
    <section class="space-y-3">
        <x-section-heading icon="signal">
            {{ __('Where the plays came from') }}
        </x-section-heading>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="space-y-2">
                <h3 class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('The pages') }}</h3>

                @forelse ($this->sources as $source)
                    <div class="flex items-center justify-between gap-3 text-sm" data-test="stats-source">
                        <span class="min-w-0 truncate">{{ $source['label'] }}</span>
                        <span class="shrink-0 font-medium tabular-nums">{{ number_format($source['plays']) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="stats-sources-empty">
                        {{ __('No plays from a known page yet.') }}
                    </p>
                @endforelse
            </div>

            <div class="space-y-2">
                <h3 class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('The sites') }}</h3>

                @forelse ($this->referrers as $referrer)
                    <div class="flex items-center justify-between gap-3 text-sm" data-test="stats-referrer">
                        <span class="min-w-0 truncate">{{ $referrer['host'] }}</span>
                        <span class="shrink-0 font-medium tabular-nums">{{ number_format($referrer['plays']) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="stats-referrers-empty">
                        {{ __('No plays from another site yet.') }}
                    </p>
                @endforelse
            </div>
        </div>
    </section>

    <p class="text-xs text-zinc-400 dark:text-zinc-500">
        {{ __('This product includes GeoLite2 data created by MaxMind.') }}
    </p>
</div>
