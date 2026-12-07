{{-- Community card. Used in the discover page
     and (in a future iteration) the user's
     profile "communities" tab.

     The card shows:
     - the community name (link to the feed)
     - the description (one line, truncated)
     - the subscriber count
     - a "join" / "joined" button, OR a "Sign in
       to join" link for guests

     The subscribe button is wired to the
     `ToggleSubscription` action via
     `wire:click`. The action returns a bool
     indicating the new subscription state;
     the card optimistically updates the
     label on click without a full page
     reload. The counter cache
     (`subscribers_count`) is maintained by
     the CommunityMember boot hook, so the
     displayed count is always in sync with
     reality.

     Props:
       - $community  -- the Community model
       - $subscribed -- whether the current
                        user is already
                        subscribed (used to
                        decide the button
                        label). The card
                        doesn't fetch this
                        itself; the
                        parent view is
                        responsible for
                        passing it in. --}}

@props([
    'community',
    'subscribed' => false,
])

@php
    /** @var \App\Models\Community $community */
@endphp

<article
    class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800"
    data-test="community-card"
    data-community-slug="{{ $community->slug }}"
>
    <div class="space-y-1">
        <a
            href="{{ route('communities.show', ['community' => $community->slug]) }}"
            class="text-lg font-semibold hover:underline"
            data-test="community-card-name"
        >
            {{ $community->name }}
        </a>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            c/{{ $community->slug }}
        </p>
    </div>

    @if ($community->description)
        <p class="line-clamp-2 text-sm text-zinc-600 dark:text-zinc-300" data-test="community-card-description">
            {{ $community->description }}
        </p>
    @endif

    <div class="flex items-center justify-between gap-2 text-sm">
        <span class="text-zinc-500 dark:text-zinc-400" data-test="community-card-subscribers">
            {{ number_format($community->subscribers_count) }} {{ $community->subscribers_count === 1 ? 'subscriber' : 'subscribers' }}
        </span>

        @auth
            @if ($community->userIsOwner(auth()->user()))
                <span class="rounded bg-zinc-100 px-2 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200" data-test="community-card-owner-badge">
                    Owner
                </span>
            @else
                <button
                    type="button"
                    wire:click="toggleSubscription({{ $community->id }})"
                    class="inline-flex items-center gap-1 rounded px-3 py-1 text-xs font-semibold {{ $subscribed ? 'bg-zinc-200 text-zinc-700 dark:bg-zinc-600 dark:text-zinc-100' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                    data-test="community-card-subscribe"
                >
                    @if ($subscribed)
                        <flux:icon.check class="h-3.5 w-3.5" />
                    @else
                        <flux:icon.plus class="h-3.5 w-3.5" />
                    @endif
                    {{ $subscribed ? 'Joined' : 'Join' }}
                </button>
            @endif
        @else
            <a
                href="{{ route('login') }}"
                class="rounded bg-rose-500 px-3 py-1 text-xs font-semibold text-white hover:bg-rose-600"
                data-test="community-card-login-prompt"
            >
                Sign in to join
            </a>
        @endauth
    </div>
</article>
