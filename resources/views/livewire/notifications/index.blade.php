<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex items-baseline justify-between">
        <h1 class="text-2xl font-semibold">{{ __('Notifications') }}</h1>
        @if ($unreadCount > 0)
            <button
                type="button"
                wire:click="markAllRead"
                class="inline-flex items-center gap-1 text-sm text-zinc-500 hover:underline"
                data-test="mark-all-read"
            >
                <flux:icon.check class="h-4 w-4" />
                {{ __('Mark all as read') }}
            </button>
        @endif
    </header>

    @if ($this->notifications->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __("You don't have any notifications yet.") }}
        </p>
    @else
        <ul class="space-y-2" data-test="notifications-list">
            @foreach ($this->notifications as $notification)
                @php
                    $data = $notification->data;
                    $isUnread = $notification->read_at === null;
                @endphp
                <li
                    wire:key="notification-{{ $notification->id }}"
                    class="flex items-start gap-3 rounded-md border p-3 {{ $isUnread ? 'border-rose-200 bg-rose-50/50 dark:border-rose-900 dark:bg-rose-950/30' : 'border-zinc-200 dark:border-zinc-700' }}"
                >
                    <div class="min-w-0 flex-1 text-sm">
                        <x-notification-text :notification="$notification" :track-url="$this->trackUrl($data['track_id'] ?? null)" />
                        <p class="mt-1 text-xs text-zinc-500">{{ $notification->created_at->diffForHumans() }}</p>
                    </div>
                    @if ($isUnread)
                        <button
                            type="button"
                            wire:click="markAsRead('{{ $notification->id }}')"
                            class="inline-flex shrink-0 items-center gap-1 text-xs text-zinc-500 hover:underline"
                            aria-label="{{ __('Mark as read') }}"
                        >
                            <flux:icon.check class="h-3.5 w-3.5" />
                            {{ __('Mark read') }}
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">
            {{ $this->notifications->links() }}
        </div>
    @endif
</div>