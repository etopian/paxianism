<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex items-baseline justify-between">
        <h1 class="text-2xl font-semibold">{{ __('Messages') }}</h1>
        <a
            href="{{ route('messages.create') }}"
            wire:navigate
            class="rounded-md bg-zinc-900 px-3 py-1.5 text-sm text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
            data-test="messages-new"
        >{{ __('New message') }}</a>
    </header>

    @if ($this->threads->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="messages-empty"
        >
            {{ __("You don't have any conversations yet.") }}
        </p>
    @else
        <ul class="space-y-2" data-test="messages-list">
            @foreach ($this->threads as $thread)
                @php
                    $unread = $this->isUnread($thread);
                    $preview = $thread->last_message_body;
                @endphp
                <li wire:key="thread-{{ $thread->id }}">
                    <a
                        href="{{ route('messages.show', ['thread' => $thread->id]) }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-md border p-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50 {{ $unread ? 'border-rose-200 bg-rose-50/50 dark:border-rose-900 dark:bg-rose-950/30' : 'border-zinc-200 dark:border-zinc-700' }}"
                        data-test="message-thread"
                    >
                        <span
                            class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-zinc-200 text-sm font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                            aria-hidden="true"
                        >{{ \Illuminate\Support\Str::substr($this->title($thread), 0, 1) }}</span>

                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="truncate font-medium {{ $unread ? 'text-zinc-900 dark:text-white' : 'text-zinc-700 dark:text-zinc-200' }}">
                                    {{ $this->title($thread) }}
                                </span>
                                @if ($unread)
                                    <span
                                        class="inline-flex size-2 shrink-0 rounded-full bg-rose-500"
                                        title="{{ __('Unread messages') }}"
                                        data-test="message-unread-dot"
                                    ></span>
                                @endif
                            </span>
                            <span class="block truncate text-sm text-zinc-500 dark:text-zinc-400">
                                {{ $preview !== null ? \Illuminate\Support\Str::limit($preview, 120) : __('No messages yet') }}
                            </span>
                        </span>

                        <span class="shrink-0 text-xs text-zinc-400 dark:text-zinc-500">
                            {{ $thread->updated_at->diffForHumans() }}
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="pt-2">
            {{ $this->threads->links() }}
        </div>
    @endif
</div>
