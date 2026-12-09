{{-- The SERVICES DIRECTORY at /services --
     the dedicated services section, with
     its own search (services only).

     Without a query the page lists every
     public service, paginated; with one
     it answers with the capped search
     results (`SearchEngine::services()`).
     The search box debounces at 400 ms
     and the query is bound to ?q=, so a
     search result set is linkable. --}}

<div class="mx-auto w-full max-w-6xl space-y-6" data-test="services-discover">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="services-discover-title">
            {{ __('Services') }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ __('Services offered by the artists of the community: mixing, mastering, session playing, artwork and more.') }}
        </p>
    </header>

    {{-- The dedicated search. Services ONLY.
         The state is the LIVEWIRE property ($wire.query),
         not an Alpine mirror: Livewire v4 does not expose
         public properties to Alpine as plain variables, and
         $wire is the documented way to read one in an
         expression. The clear button is a single CSP-safe
         expression -- the morph clears the input for us. --}}
    <div class="space-y-2" data-test="services-search">
        <label for="services-search-input" class="sr-only">{{ __('Search services') }}</label>
        <div class="relative">
            <flux:icon.magnifying-glass class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" />
            <input
                id="services-search-input"
                type="search"
                wire:model.live.debounce.400ms="query"
                placeholder="{{ __('Search services…') }}"
                maxlength="100"
                class="block w-full rounded-full border border-zinc-200 bg-white py-2 pl-9 pr-10 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-500/30 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                data-test="services-search-input"
            />
            <button
                type="button"
                x-show="$wire.query !== ''"
                x-on:click="$wire.set('query', '', true)"
                class="absolute right-2 top-1/2 -translate-y-1/2 inline-flex h-6 w-6 items-center justify-center rounded-full text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                title="{{ __('Clear the search') }}"
                aria-label="{{ __('Clear the search') }}"
                data-test="services-search-clear"
                x-cloak
            >
                <flux:icon.x-mark class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>

    @if ($this->searching)
        <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="services-search-summary">
            {{ __('Services matching ":query".', ['query' => $this->searchQueryDisplay()]) }}
        </p>
    @endif

    @if ($this->services->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700" data-test="services-empty">
            <p class="text-zinc-600 dark:text-zinc-400">
                @if ($this->searching)
                    {{ __('No services match your search.') }}
                @else
                    {{ __('No services yet.') }}
                @endif
            </p>
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="services-grid">
            @foreach ($this->services as $service)
                <x-service-card :service="$service" />
            @endforeach
        </div>

        @if (! $this->searching)
            <div class="mt-6">
                {{ $this->services->links() }}
            </div>
        @endif
    @endif
</div>
