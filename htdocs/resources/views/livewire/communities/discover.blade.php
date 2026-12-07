{{-- Communities index. A paginated grid of
     every public community, sorted by
     `subscribers_count DESC`. Mounted at
     `/communities`.

     The grid uses the same `community-card`
     Blade partial that the user's profile tab
     uses, so a community looks identical
     wherever it's rendered. Each card shows
     the name, a one-line description, the
     subscriber count, and a "join" /
     "joined" button. The button is wired to
     the `ToggleSubscription` action via
     `wire:click`; for guests the button is
     replaced with a "Sign in to join" link
     that points at /login. --}}

<div class="mx-auto w-full max-w-6xl space-y-6" data-test="community-discover">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-discover-title">
                Communities
            </h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                Browse public communities.
            </p>
        </div>
        @auth
            <a
                href="{{ route('communities.create') }}"
                class="rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-600"
                data-test="community-discover-create"
            >
                Create community
            </a>
        @endauth
    </header>

    @if ($communities->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700" data-test="community-discover-empty">
            <p class="text-zinc-600 dark:text-zinc-400">
                No communities yet.
                @auth
                    <a href="{{ route('communities.create') }}" class="text-rose-500 hover:text-rose-600">Create the first one</a>.
                @endauth
            </p>
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="community-discover-grid">
            @foreach ($communities as $community)
                <x-community-card
                    :community="$community"
                    :subscribed="in_array($community->id, $subscribedIds, true)"
                />
            @endforeach
        </div>

        <div class="mt-6">
            {{ $communities->links() }}
        </div>
    @endif
</div>
