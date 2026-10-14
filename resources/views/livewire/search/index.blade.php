<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header>
        <h1 class="text-2xl font-semibold">
            @if (trim($query) === '')
                {{ __('Search') }}
            @else
                {{ __('Results for') }} "{{ $query }}"
            @endif
        </h1>
    </header>

    @if (trim($query) === '')
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __('Type something in the search bar to find tracks, people, and tags.') }}
        </p>
    @else
        @if ($this->tracks->isEmpty() && $this->users->isEmpty() && $this->tags->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                {{ __('No matches.') }}
            </p>
        @endif

        @if ($this->tracks->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-lg font-medium">{{ __('Tracks') }} <span class="text-sm text-zinc-500">·</span> <span class="text-sm text-zinc-500">{{ $this->tracks->count() }}</span></h2>
                <div class="space-y-2" data-test="search-tracks">
                    @foreach ($this->tracks as $track)
                        <x-track-card-soundcloud :track="$track" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($this->users->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-lg font-medium">{{ __('People') }} <span class="text-sm text-zinc-500">·</span> <span class="text-sm text-zinc-500">{{ $this->users->count() }}</span></h2>
                <ul class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="search-users">
                    @foreach ($this->users as $user)
                        <li class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            @if ($user->avatar_path)
                                <img src="{{ \App\Support\StorageUrl::public($user->avatar_path, $user->avatarVersion()) }}" alt="{{ $user->name }}" class="h-10 w-10 rounded-full object-cover" />
                            @else
                                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-500 text-sm font-medium text-white">{{ $user->initials() }}</div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="/u/{{ $user->username }}" wire:navigate class="truncate text-sm font-medium hover:underline">{{ $user->name }}</a>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">&#64;{{ $user->username }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($this->tags->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-lg font-medium">{{ __('Tags') }}</h2>
                <div class="flex flex-wrap gap-2" data-test="search-tags">
                    @foreach ($this->tags as $tag)
                        <a
                            href="/tags/{{ $tag }}"
                            wire:navigate
                            class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700"
                        >#{{ $tag }}</a>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>