<div class="mx-auto max-w-3xl space-y-6">
    <header>
        <h1 class="text-2xl font-semibold">
            {{ $playlist === null ? __('New playlist') : __('Edit playlist') }}
        </h1>
    </header>

    @if (session('status'))
        <div class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200" data-test="playlist-saved">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-4">
        <flux:input
            wire:model="title"
            :label="__('Title')"
            type="text"
            required
            autofocus
            maxlength="255"
        />

        <flux:textarea
            wire:model="description"
            :label="__('Description')"
            :placeholder="__('Optional. What is this playlist about?')"
            rows="3"
            maxlength="2000"
        />

        <label class="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                wire:model="isPublic"
                class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500"
            />
            {{ __('Public') }}
            <span class="text-zinc-500">— {{ __('Anyone can view this playlist.') }}</span>
        </label>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="playlist-save">
                {{ $playlist === null ? __('Create playlist') : __('Save changes') }}
            </flux:button>
        </div>
    </form>

    @if ($playlist !== null)
        <hr class="border-zinc-200 dark:border-zinc-700" />

        <section class="space-y-4">
            <h2 class="text-lg font-medium">{{ __('Tracks') }}</h2>

            <div class="space-y-2">
                <flux:input
                    wire:model.live.debounce.300ms="trackSearch"
                    :label="__('Add a track')"
                    type="search"
                    :placeholder="__('Search public tracks by title…')"
                />

                @if (trim($trackSearch) !== '')
                    @if ($this->trackResults->isEmpty())
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('No matches.') }}</p>
                    @else
                        <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="track-search-results">
                            @foreach ($this->trackResults as $result)
                                <li class="flex items-center gap-3 p-2">
                                    <div class="min-w-0 flex-1">
                                        <a
                                            href="{{ route('tracks.show', ['track' => $result->slug]) }}"
                                            wire:navigate
                                            class="truncate text-sm font-medium hover:underline"
                                        >{{ $result->title }}</a>
                                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $result->user->name }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="addTrack({{ $result->id }})"
                                        class="shrink-0 rounded-md bg-zinc-900 px-2 py-1 text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900"
                                        data-test="playlist-add-track"
                                    >{{ __('Add') }}</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>

            @if ($this->tracks->isEmpty())
                <p class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    {{ __('This playlist is empty.') }}
                </p>
            @else
                <ul class="space-y-1" data-test="playlist-edit-tracks">
                    @foreach ($this->tracks as $track)
                        <li class="flex items-center gap-2">
                            <x-track-card :track="$track" :show-uploader="false" />
                            <button
                                type="button"
                                wire:click="removeTrack({{ $track->id }})"
                                wire:confirm="{{ __('Remove this track from the playlist?') }}"
                                class="shrink-0 rounded-md p-2 text-zinc-500 hover:bg-zinc-100 hover:text-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:bg-zinc-800"
                                aria-label="{{ __('Remove from playlist') }}"
                            >
                                <flux:icon.x-mark class="h-4 w-4" />
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>