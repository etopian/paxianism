<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-baseline justify-between gap-2">
        <h1 class="text-2xl font-semibold">{{ __('New message') }}</h1>
        <a
            href="{{ route('messages.index') }}"
            wire:navigate
            class="text-sm text-zinc-500 hover:underline"
            data-test="messages-back"
        >{{ __('All messages') }}</a>
    </header>

    <div class="max-w-xl space-y-3">
        <div>
            <label for="message-recipient-search" class="sr-only">{{ __('Search people') }}</label>
            <input
                id="message-recipient-search"
                type="search"
                wire:model.live.debounce.300ms="query"
                placeholder="{{ __('Search people by name or username…') }}"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="message-recipient-search"
            />
        </div>

        @if (trim($query) === '')
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Type a name or username to find someone to message.') }}
            </p>
        @elseif ($this->results->isEmpty())
            <p
                class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="message-recipient-empty"
            >
                {{ __('Nobody found that name.') }}
            </p>
        @else
            <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="message-recipient-results">
                @foreach ($this->results as $result)
                    <li wire:key="recipient-{{ $result->id }}">
                        <button
                            type="button"
                            wire:click="open({{ $result->id }})"
                            class="flex w-full items-center gap-3 px-3 py-2.5 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800"
                            data-test="message-recipient"
                        >
                            <span
                                class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-200 font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                aria-hidden="true"
                            >
                                <flux:icon.user class="h-4 w-4" />
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-zinc-800 dark:text-zinc-100">{{ $result->name }}</span>
                                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ '@'.$result->username }}</span>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
