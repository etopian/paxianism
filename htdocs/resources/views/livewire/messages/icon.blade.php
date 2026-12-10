{{-- The message icon in the header.

     It shows the number of unread messages and -- because it
     listens to the account's own broadcast channel -- it is also
     what tells the user that a NEW message arrived while they
     were on another page: the icon pulses and a small
     notification pops up underneath it.

     Everything the pop-up shows is server-rendered (the
     component passes the details of the newest message down as
     `$arrival`), so there is no client-side templating and no
     second round trip to render it.

     The badge follows the account's own broadcast channel: the
     server announces every new notification on `users.{id}` and
     the icon re-reads the count when it hears one. Without a
     broadcaster the component falls back to a poll, so the badge
     still moves (later).

     The `x-data` scope holds the "is the pop-up open" flag. It
     starts closed and is flipped open when the arrival arrives.
     The pop-up closes itself after ten seconds (and tells the
     server, so it does not come back on the next poll). --}}
<div
    class="relative"
    @if (! $liveUpdates)
        wire:poll.10s.visible="refreshUnread"
    @endif
    x-data="messagesIcon()"
    x-on:message-received.window="show()"
    x-on:user-notification.window="$wire.refreshUnread()"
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

        {{-- 30% bigger below `lg` -- the icon-only mobile row
             (see the header's nav icons). --}}
        <flux:icon name="chat-bubble-left-right" class="size-[1.625rem] lg:size-5" />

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
            x-init="scheduleClose()"
            @class([
                'absolute right-0 top-10 z-50 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white p-3 shadow-lg',
                'dark:border-zinc-700 dark:bg-zinc-900',
            ])
            role="status"
            aria-live="polite"
            data-test="message-notification"
        >
            <div class="flex items-start gap-2">
                {{-- Accounts have no avatar: senders are shown by
                     their initial, never their public persona. --}}
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-rose-500 text-xs font-semibold text-white">
                    {{ mb_strtoupper(mb_substr($arrival['actor_name'], 0, 1)) }}
                </span>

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
