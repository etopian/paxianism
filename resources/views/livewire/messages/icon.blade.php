{{-- The message icon in the header.

     It shows the number of unread messages and -- because the
     component polls in the background -- it is also what tells the
     user that a NEW message arrived while they were on another
     page: the icon pulses and a small notification pops up
     underneath it.

     Everything the pop-up shows is server-rendered (the
     component passes the details of the newest message down as
     `$arrival`), so there is no client-side templating and no
     second round trip to render it.

     The `x-data` scope holds the "is the pop-up open" flag. It
     starts closed and is flipped open when the arrival arrives.
     The pop-up closes itself after ten seconds (and tells the
     server, so it does not come back on the next poll). --}}
<div
    class="relative"
    wire:poll.10s.visible="poll"
    x-data="{ open: false }"
    x-on:message-received.window="open = true"
>
    <a
        href="{{ route('messages.index') }}"
        wire:navigate
        class="relative inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
        aria-label="{{ __('Messages') }}"
        data-test="messages-link"
    >
        @if ($arrival !== null)
            {{-- A ping ring that draws the eye to the icon. --}}
            <span
                class="absolute inset-0 animate-ping rounded-full bg-rose-400/70"
                aria-hidden="true"
            ></span>
        @endif

        <flux:icon name="chat-bubble-left-right" class="size-5" />

        @if ($unread > 0)
            <span
                class="absolute -right-0.5 -top-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold text-white"
                data-test="messages-unread-badge"
            >{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </a>

    @if ($arrival !== null)
        <div
            x-show="open"
            x-cloak
            x-init="setTimeout(() => { open = false; $wire.dismiss() }, 10000)"
            @class([
                'absolute right-0 top-10 z-50 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white p-3 shadow-lg',
                'dark:border-zinc-700 dark:bg-zinc-900',
            ])
            role="status"
            aria-live="polite"
            data-test="message-notification"
        >
            <div class="flex items-start gap-2">
                @if ($arrival['avatar_path'])
                    <img
                        src="{{ \App\Support\StorageUrl::public($arrival['avatar_path'], $arrival['avatar_version']) }}"
                        alt="{{ $arrival['actor_name'] }}"
                        class="h-8 w-8 shrink-0 rounded-full object-cover"
                    />
                @else
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-rose-500 text-xs font-semibold text-white">
                        {{ mb_strtoupper(mb_substr($arrival['actor_name'], 0, 1)) }}
                    </span>
                @endif

                <div class="min-w-0 flex-1">
                    <p class="text-sm text-zinc-900 dark:text-zinc-100">
                        <a
                            href="{{ route('messages.show', ['thread' => (int) $arrival['thread_id']]) }}"
                            wire:navigate
                            class="font-medium hover:underline"
                        >{{ $arrival['actor_name'] }}</a>
                        {{ __('sent you a message') }}
                    </p>

                    <p class="mt-1 line-clamp-2 text-xs text-zinc-600 dark:text-zinc-400">
                        {{ $arrival['body'] }}
                    </p>

                    <a
                        href="{{ route('messages.show', ['thread' => (int) $arrival['thread_id']]) }}"
                        wire:navigate
                        class="mt-2 inline-block text-xs font-medium text-rose-600 hover:underline dark:text-rose-400"
                        data-test="message-notification-open"
                    >{{ __('Open conversation') }}</a>
                </div>

                <button
                    type="button"
                    wire:click="dismiss"
                    class="shrink-0 rounded-md p-1 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                    aria-label="{{ __('Dismiss') }}"
                    data-test="message-notification-dismiss"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    @endif
</div>
