{{-- The notification bell in the header bar.

     It shows the number of unread notifications -- the bell
     "lights up" (rose) while there are any -- and opens a small
     dropdown with the most recent notifications and a link to
     the notifications page.

     The dropdown is opened by Alpine (instantly -- the content
     is already rendered), while the badge follows the account's
     own broadcast channel: the server announces every new
     notification on `users.{id}` and the bell re-reads the count
     when it hears one. Without a broadcaster the component falls
     back to a poll, so the badge still moves (later). --}}
<div
    class="relative"
    @if (! $liveUpdates)
        wire:poll.15s.visible="refreshUnread"
    @endif
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
    x-on:user-notification.window="$wire.refreshUnread()"
>
    <button
        type="button"
        x-on:click="open = ! open"
        :aria-expanded="open ? 'true' : 'false'"
        aria-label="{{ $unread > 0 ? __('Notifications, :count unread', ['count' => $unread]) : __('Notifications') }}"
        title="{{ __('Notifications') }}"
        class="relative flex h-8 w-8 items-center justify-center rounded-md transition hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:bg-zinc-800"
        data-test="notifications-bell"
    >
        {{-- The bell turns rose while there is something new.
             The class is rendered by the server (the component
             polls, so it re-renders) -- Livewire does NOT expose
             its public properties to Alpine as plain variables in
             v4, so an `:class="$unread > 0 ..."` binding would
             throw "unread is not defined". --}}
        {{-- 30% bigger below `lg` -- the icon-only mobile row
             (see the header's nav icons). --}}
        <svg
            class="size-[1.625rem] lg:size-5 transition-colors {{ $unread > 0 ? 'text-rose-500' : 'text-zinc-600 dark:text-zinc-300' }}"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <path d="M12 3a6 6 0 0 0-6 6c0 3-1 4-1 4h14s-1-1-1-4a6 6 0 0 0-6-6Z"/>
            <path d="M10.3 17a2 2 0 0 0 3.4 0"/>
        </svg>

        @if ($unread > 0)
            <span
                class="absolute -right-0.5 -top-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold text-white"
                data-test="notifications-unread-badge"
            >{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.origin.top.right
        @class([
            'absolute right-0 top-10 z-50 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg',
            'dark:border-zinc-700 dark:bg-zinc-900',
        ])
        role="dialog"
        aria-label="{{ __('Notifications') }}"
        data-test="notifications-dropdown"
    >
        <div class="flex items-center justify-between border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
            <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                {{ __('Notifications') }}
            </span>

            @if ($unread > 0)
                <button
                    type="button"
                    wire:click="markAllRead"
                    class="inline-flex items-center gap-1 text-xs text-zinc-500 hover:underline"
                    data-test="notifications-dropdown-mark-all"
                >
                    <flux:icon.check class="h-3.5 w-3.5" />
                    {{ __('Mark all as read') }}
                </button>
            @endif
        </div>

        @if ($recent->isEmpty())
            <p class="px-3 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="notifications-dropdown-empty">
                {{ __("You don't have any notifications yet.") }}
            </p>
        @else
            <ul class="max-h-80 divide-y divide-zinc-100 overflow-y-auto dark:divide-zinc-800" data-test="notifications-dropdown-list">
                @foreach ($recent as $notification)
                    @php $data = $notification->data; @endphp
                    <li
                        wire:key="bell-notification-{{ $notification->id }}"
                        class="px-3 py-2 text-sm {{ $notification->read_at === null ? 'bg-rose-50/60 dark:bg-rose-950/20' : '' }}"
                    >
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <x-notification-text :notification="$notification" :track-url="$this->trackUrl($data['track_id'] ?? null)" />
                                <p class="mt-0.5 text-xs text-zinc-500">{{ $notification->created_at->diffForHumans() }}</p>
                            </div>

                            @if ($notification->read_at === null)
                                <button
                                    type="button"
                                    wire:click="markAsRead('{{ $notification->id }}')"
                                    class="shrink-0 rounded-md p-1 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                    aria-label="{{ __('Mark as read') }}"
                                    data-test="notifications-dropdown-mark-read"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M18 6 6 18M6 6l12 12"/>
                                    </svg>
                                </button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="border-t border-zinc-200 px-3 py-2 dark:border-zinc-700">
            <a
                href="{{ route('notifications.index') }}"
                wire:navigate
                x-on:click="open = false"
                class="text-xs font-medium text-rose-600 hover:underline dark:text-rose-400"
                data-test="notifications-dropdown-view-all"
            >{{ __('View all notifications') }}</a>
        </div>
    </div>
</div>
