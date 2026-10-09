<div class="mx-auto max-w-4xl space-y-6">
    <header class="flex flex-col items-start gap-4 sm:flex-row sm:items-center sm:gap-6">
        @if ($user->avatar_path)
            <img
                src="{{ \App\Support\StorageUrl::public($user->avatar_path) }}"
                alt="{{ $user->name }}"
                class="h-24 w-24 shrink-0 rounded-full object-cover shadow"
            />
        @else
            <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-full bg-rose-500 text-2xl font-medium text-white">
                {{ $user->initials() }}
            </div>
        @endif

        <div class="min-w-0 flex-1">
            <h1 class="truncate text-2xl font-semibold">{{ $user->name }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">&#64;{{ $user->username }}</p>
            @if ($user->bio)
                <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $user->bio }}</p>
            @endif
        </div>

        @auth
            @if (! $isOwner)
                <button
                    type="button"
                    wire:click="toggleFollow"
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    data-test="profile-follow-button"
                >
                    <span>{{ $this->isFollowing ? __('Following') : __('Follow') }}</span>
                </button>
            @endif
        @endauth
    </header>

    <dl class="grid grid-cols-3 gap-4 rounded-lg border border-zinc-200 p-4 text-center text-sm dark:border-zinc-700">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
            <dd class="text-lg font-semibold tabular-nums" data-test="profile-tracks-count">{{ $user->tracks_count }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Followers') }}</dt>
            <dd class="text-lg font-semibold tabular-nums" data-test="profile-followers-count">{{ $user->followers_count }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Following') }}</dt>
            <dd class="text-lg font-semibold tabular-nums">{{ $user->following_count }}</dd>
        </div>
    </dl>

    <section class="space-y-4">
        <h2 class="text-lg font-medium">
            {{ $isOwner ? __('Your tracks') : __('Tracks') }}
            <span class="text-zinc-500">·</span>
            <span class="text-zinc-500">{{ $this->tracks->total() }}</span>
        </h2>

        @if ($this->tracks->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                @if ($isOwner)
                    {{ __('You haven\'t uploaded anything yet.') }}
                    <a href="{{ route('tracks.upload') }}" wire:navigate class="font-medium underline">{{ __('Upload your first track') }}</a>
                @else
                    {{ __('No public tracks yet.') }}
                @endif
            </p>
        @else
            <div class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="profile-tracks-grid">
                @foreach ($this->tracks as $track)
                    <x-track-card :track="$track" :show-uploader="false" />
                @endforeach
            </div>

            <div class="mt-4">
                {{ $this->tracks->links() }}
            </div>
        @endif
    </section>
</div>