{{-- Community feed page. Mounted at
     `/c/{community:slug}`. Renders the list
     of posts (sortable via the URL `?sort=`
     query string), the community header, and
     the right-hand sidebar (description,
     mods, mod tools for moderators).

     The layout is a 2-column grid: posts on
     the left (col-span-3), sidebar on the
     right (col-span-1). On mobile the
     sidebar stacks below the feed. The
     header spans the full width at the top.

     Pinned posts always sort to the top of
     the feed regardless of the chosen sort.
     The pin badge is rendered on the post
     card. --}}

<div class="mx-auto w-full max-w-6xl space-y-6" data-test="community-show" data-community-slug="{{ $community->slug }}">
    <header class="space-y-3 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-header">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-header-name">
                    {{ $community->name }}
                </h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    c/{{ $community->slug }} &middot;
                    <span data-test="community-header-subscribers">{{ number_format($community->subscribers_count) }} {{ $community->subscribers_count === 1 ? 'subscriber' : 'subscribers' }}</span>
                </p>
            </div>

            <div class="flex items-center gap-2">
                @auth
                    @if ($community->userIsOwner(auth()->user()))
                        <span class="rounded bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-test="community-header-owner-badge">
                            Owner
                        </span>
                    @else
                        <button
                            type="button"
                            wire:click="toggleSubscription"
                            class="rounded-md px-4 py-2 text-sm font-semibold {{ $viewerMembership ? 'bg-zinc-200 text-zinc-700 dark:bg-zinc-600 dark:text-zinc-100' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                            data-test="community-header-subscribe"
                        >
                            {{ $viewerMembership ? 'Joined' : 'Join' }}
                        </button>
                    @endif
                @else
                    <a
                        href="{{ route('login') }}"
                        class="rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-600"
                    >
                        Sign in to join
                    </a>
                @endauth
            </div>
        </div>

        @if ($community->description)
            <p class="text-sm text-zinc-700 dark:text-zinc-300" data-test="community-header-description">
                {{ $community->description }}
            </p>
        @endif

        @if ($viewerIsBanned)
            <div class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-200" data-test="community-header-banned-banner">
                You are banned from this community. You can still view it, but you cannot post, comment, or vote.
            </div>
        @endif
    </header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <main class="space-y-4 lg:col-span-3" data-test="community-feed">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-1 text-sm" data-test="community-sort-tabs">
                    @foreach (['hot' => 'Hot', 'new' => 'New', 'top' => 'Top', 'controversial' => 'Controversial'] as $key => $label)
                        <a
                            href="{{ route('communities.show', ['community' => $community->slug, 'sort' => $key]) }}"
                            @class([
                                'rounded-md px-3 py-1',
                                'bg-rose-500 text-white' => $sort === $key,
                                'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700' => $sort !== $key,
                            ])
                            data-test="community-sort-tab"
                            data-sort="{{ $key }}"
                        >
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                @auth
                    @if ($community->userCan(auth()->user(), \App\Enums\CommunityPermission::Post) && ! $viewerIsBanned)
                        <a
                            href="{{ route('communities.submit', ['community' => $community->slug]) }}"
                            class="rounded-md bg-rose-500 px-3 py-1 text-sm font-semibold text-white hover:bg-rose-600"
                            data-test="community-submit-link"
                        >
                            + Create post
                        </a>
                    @endif
                @endauth
            </div>

            @if ($posts->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700" data-test="community-feed-empty">
                    <p class="text-zinc-600 dark:text-zinc-400">
                        No posts yet.
                        @auth
                            @if ($community->userCan(auth()->user(), \App\Enums\CommunityPermission::Post))
                                <a href="{{ route('communities.submit', ['community' => $community->slug]) }}" class="text-rose-500 hover:text-rose-600">Be the first to post</a>.
                            @endif
                        @endauth
                    </p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($posts as $post)
                        <x-community-post :post="$post" :community="$community" />
                    @endforeach
                </div>

                <div class="mt-4">
                    {{ $posts->links() }}
                </div>
            @endif
        </main>

        <aside class="space-y-4 lg:col-span-1" data-test="community-sidebar">
            <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-sidebar-about">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">About</h2>
                @if ($community->description)
                    <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $community->description }}</p>
                @else
                    <p class="mt-2 text-sm italic text-zinc-500 dark:text-zinc-400">No description.</p>
                @endif
                <dl class="mt-3 space-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                    <div class="flex justify-between">
                        <dt>Created</dt>
                        <dd>{{ $community->created_at?->diffForHumans() }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Subscribers</dt>
                        <dd>{{ number_format($community->subscribers_count) }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-sidebar-mods">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Moderators</h2>
                <div class="mt-2 text-sm">
                    <a
                        href="{{ route('profile.show', ['user' => $community->owner->username]) }}"
                        class="text-zinc-700 hover:underline dark:text-zinc-200"
                    >
                        @u{{ $community->owner->username }}
                    </a>
                    <a
                        href="{{ route('communities.mods', ['community' => $community->slug]) }}"
                        class="ml-2 text-xs text-rose-500 hover:text-rose-600"
                    >
                        View all
                    </a>
                </div>
            </div>

            @if ($viewerIsMod)
                <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-900/30" data-test="community-sidebar-mod-tools">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-200">Mod tools</h2>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li>
                            <a
                                href="{{ route('communities.modlog', ['community' => $community->slug]) }}"
                                class="text-amber-700 hover:underline dark:text-amber-200"
                            >
                                Mod log
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('communities.banned', ['community' => $community->slug]) }}"
                                class="text-amber-700 hover:underline dark:text-amber-200"
                            >
                                Banned users
                            </a>
                        </li>
                        @if ($community->userIsAdmin(auth()->user()))
                            <li>
                                <a
                                    href="{{ route('communities.settings', ['community' => $community->slug]) }}"
                                    class="text-amber-700 hover:underline dark:text-amber-200"
                                >
                                    Settings
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</div>
