<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-baseline justify-between gap-2">
        <h1 class="text-2xl font-semibold" data-test="message-thread-title">{{ $this->title }}</h1>
        <a
            href="{{ route('messages.index') }}"
            wire:navigate
            class="text-sm text-zinc-500 hover:underline"
            data-test="messages-back"
        >{{ __('All messages') }}</a>
    </header>

    <ol class="space-y-3" data-test="message-list">
        @forelse ($this->messages as $message)
            @php
                $mine = $message->user_id === auth()->id();
            @endphp
            <li
                wire:key="message-{{ $message->id }}"
                class="flex {{ $mine ? 'justify-end' : 'justify-start' }}"
                data-test="message-item"
            >
                <div
                    class="max-w-[42rem] rounded-2xl px-4 py-2.5 text-sm {{ $mine ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' : 'border border-zinc-200 bg-white text-zinc-800 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100' }}"
                >
                    @unless ($mine)
                        <p class="mb-1 text-xs font-semibold opacity-70">{{ $message->user?->name }}</p>
                    @endunless
                    <p class="whitespace-pre-wrap break-words">{{ $message->body }}</p>
                    <p class="mt-1 flex items-center justify-end gap-1.5 text-right text-[11px] opacity-60">
                        {{ $message->created_at->diffForHumans() }}

                        @if (in_array((int) $message->id, $this->deletableIds, true))
                            {{-- Delete. The sender can take back their
                                 own words while nobody has read them
                                 -- or within 10 minutes of posting
                                 (`Conversation::canBeDeleted()`).
                                 The message is SOFT deleted, so it
                                 disappears for EVERYONE in the
                                 conversation (the thread history, the
                                 inbox preview and the header
                                 notification all read through the
                                 model, whose scope hides the deleted
                                 rows). `wire:confirm` is the one
                                 extra step -- a mis-click must not
                                 silently destroy a message. --}}
                            <button
                                type="button"
                                wire:click="deleteMessage({{ $message->id }})"
                                wire:confirm="{{ __('Delete this message?') }}"
                                class="inline-flex items-center hover:opacity-100"
                                title="{{ __('Delete message') }}"
                                aria-label="{{ __('Delete message') }}"
                                data-test="message-delete"
                            >
                                <flux:icon.trash class="h-3 w-3" />
                            </button>
                        @endif
                    </p>
                </div>
            </li>
        @empty
            <li
                class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="message-empty"
            >
                {{ __('No messages yet. Say something!') }}
            </li>
        @endforelse
    </ol>

    {{-- The box sends on Enter (the SoundCloud / Twitter
         convention): Enter sends the message, Shift+Enter inserts
         a newline.

         The handler submits the FORM (`requestSubmit()`), so the
         same code path runs as when the Send button is clicked:
         the deferred `wire:model` value travels with the request
         and Livewire's `wire:submit` calls `reply()`.

         Two guards: Shift+Enter keeps the newline, and an IME
         composition (`event.isComposing`) is never interrupted --
         pressing Enter to confirm a candidate would otherwise
         send the half-typed message. --}}
    <form
        wire:submit="reply"
        class="sticky bottom-[calc(var(--player-height,3rem)+0.5rem)] rounded-xl border border-zinc-200 bg-white p-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
    >
        <div class="flex items-end gap-2">
            <label for="message-body" class="sr-only">{{ __('Message') }}</label>
            <textarea
                id="message-body"
                wire:model="body"
                rows="1"
                placeholder="{{ __('Write a message…') }}"
                x-on:keydown.enter="if (! event.shiftKey && ! event.isComposing && $el.value.trim() !== '') { event.preventDefault(); $el.closest('form').requestSubmit(); }"
                class="max-h-40 min-h-[2.5rem] flex-1 resize-y rounded-md border-0 bg-transparent px-2 py-2 text-sm focus:ring-0 focus:outline-none"
                data-test="message-input"
            ></textarea>
            <button
                type="submit"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-50 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                wire:loading.attr="disabled"
                data-test="message-send"
            >
                <flux:icon.paper-airplane class="h-4 w-4" />
                {{ __('Send') }}
            </button>
        </div>

        {{-- The shortcut hint (the track page's comment composer
             has the same one). --}}
        <p
            class="mt-1 flex items-center gap-1.5 px-1 text-xs text-zinc-500 dark:text-zinc-400"
            data-test="message-hint"
        >
            <span>
                {{ __('Press') }}
                <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Enter</kbd>
                {{ __('to send') }}
            </span>
            <span aria-hidden="true" class="text-zinc-300 dark:text-zinc-600">·</span>
            <span>
                <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Shift</kbd>
                +
                <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Enter</kbd>
                {{ __('for a new line') }}
            </span>
        </p>
    </form>

    @error('body')
        <p class="text-sm text-red-600 dark:text-red-400" data-test="message-error">{{ $message }}</p>
    @enderror
</div>
