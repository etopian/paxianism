{{-- Single community post card. Used in the
     community feed (Phase 3) and in the
     search results (future).

     The card shows:
     - upvote / downvote arrows with the
       current score (authed users only --
       guests see a static score badge)
     - the post title (link to the post
       page)
     - the post metadata: author, kind,
       created-at, comment count, optional
       flair
     - an optional pinned-track / pinned-
       article card preview
     - a "pinned" badge for posts with
       `is_pinned = true`
     - a "[removed]" placeholder for posts
       with `removed_at` set (the title
       and body are hidden but the row
       remains in the table for the
       comment thread)

     Props:
       - $post      -- the CommunityPost model
       - $community -- the parent community
                       (passed in so the
                       component doesn't have
                       to re-query the
                       relation for every
                       card) --}}

@props([
    'post',
    'community',
])

@php
    /** @var \App\Models\CommunityPost $post */
    /** @var \App\Models\Community $community */
@endphp

<article
    @class([
        'flex gap-3 rounded-lg border bg-white p-4 dark:bg-zinc-800',
        'border-amber-300 dark:border-amber-800' => $post->is_pinned,
        'border-zinc-200 dark:border-zinc-700' => ! $post->is_pinned,
    ])
    data-test="community-post"
    data-post-id="{{ $post->id }}"
>
    <div class="flex flex-col items-center gap-1 text-xs" data-test="community-post-vote-controls">
        @auth
            <button
                type="button"
                wire:click="vote({{ $post->id }}, 1)"
                @class([
                    'rounded p-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                    'text-rose-500' => $post->personaVote(\App\Support\ActingPersona::current()) === 1,
                    'text-zinc-400' => $post->personaVote(\App\Support\ActingPersona::current()) !== 1,
                ])
                aria-label="Upvote"
                data-test="community-post-upvote"
            ><flux:icon.arrow-up class="h-4 w-4" /></button>
        @endauth

        <span class="font-semibold" data-test="community-post-score">{{ $post->score }}</span>

        @auth
            <button
                type="button"
                wire:click="vote({{ $post->id }}, -1)"
                @class([
                    'rounded p-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                    'text-blue-500' => $post->personaVote(\App\Support\ActingPersona::current()) === -1,
                    'text-zinc-400' => $post->personaVote(\App\Support\ActingPersona::current()) !== -1,
                ])
                aria-label="Downvote"
                data-test="community-post-downvote"
            ><flux:icon.arrow-down class="h-4 w-4" /></button>
        @endauth
    </div>

    <div class="min-w-0 flex-1 space-y-2">
        <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
            @if ($post->is_pinned)
                <span class="rounded bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-test="community-post-pinned-badge">
                    Pinned
                </span>
            @endif
            @if ($post->flair)
                <span class="rounded bg-zinc-100 px-2 py-0.5 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200" data-test="community-post-flair">
                    {{ $post->flair }}
                </span>
            @endif
            <span>
                Posted by
                @if ($post->persona->isBlocked())
                    {{-- A BLOCKED persona is not linked: its profile
                         page 404s, so the name renders as plain
                         text (the moderation-surface rule). --}}
                    <span class="text-zinc-500 dark:text-zinc-400">{{ $post->persona->name }}</span>
                @else
                    <a
                        href="{{ route('persona.show', ['persona' => $post->persona->slug]) }}"
                        class="hover:underline"
                    >{{ $post->persona->name }}</a>
                @endif
            </span>
            <span>{{ $post->created_at->diffForHumans() }}</span>
        </div>

        @if ($post->isRemoved())
            <p class="text-sm italic text-zinc-500 dark:text-zinc-400" data-test="community-post-removed">
                [removed]
            </p>
        @else
            <h3 class="text-base font-medium">
                <a
                    href="{{ route('community_posts.show', ['community' => $community->slug, 'post' => $post->id]) }}"
                    class="hover:underline"
                    data-test="community-post-title"
                >
                    @if ($post->title)
                        {{ $post->title }}
                    @elseif ($post->kind === \App\Enums\CommunityPostKind::Link)
                        {{ $post->link_url }}
                    @else
                        Untitled post
                    @endif
                </a>
            </h3>

            {{-- Image-kind posts get a small
                 thumbnail in the feed card so
                 the user can tell at a glance
                 that the post is an image
                 (vs. a long text post). The
                 image links to the post page
                 so the click target is the
                 whole card. We do NOT show the
                 caption preview in the feed
                 -- the post show page is
                 where the caption belongs. --}}
            @if ($post->kind === \App\Enums\CommunityPostKind::Image && $post->hasImage())
                <a
                    href="{{ route('community_posts.show', ['community' => $community->slug, 'post' => $post->id]) }}"
                    class="block"
                    data-test="community-post-image-link"
                >
                    <img
                        src="{{ $post->imageUrl() }}"
                        alt="{{ $post->title ?? 'Post image' }}"
                        class="max-h-48 rounded-md object-cover"
                        data-test="community-post-image"
                    >
                </a>
            @endif

            @if ($post->body && $post->kind === \App\Enums\CommunityPostKind::Text)
                <p class="line-clamp-3 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ \Illuminate\Support\Str::limit(strip_tags($post->body), 200) }}
                </p>
            @elseif ($post->kind === \App\Enums\CommunityPostKind::Link)
                <a
                    href="{{ $post->link_url }}"
                    target="_blank"
                    rel="noopener noreferrer nofollow"
                    class="break-all text-sm text-rose-500 hover:text-rose-600"
                >
                    {{ $post->link_url }}
                </a>
            @endif

            {{-- Inline music card when a track is pinned to
                 this post. The `pinnedTrack` relation is
                 eager-loaded by the feed queries; if it's
                 somehow missing (e.g. the pinned track was
                 hard-deleted), `pinnedItem()` falls back to
                 null and the card is simply not rendered. --}}
            @php
                $pinnedTrack = null;
                if ($post->pinned_track_id) {
                    $pinnedTrack = $post->relationLoaded('pinnedTrack')
                        ? $post->pinnedTrack
                        : $post->pinnedTrack()->with('persona')->first();
                }
            @endphp
            @if ($pinnedTrack)
                <x-community-track-card :track="$pinnedTrack" />
            @endif
        @endif

        <div class="flex items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
            <a
                href="{{ route('community_posts.show', ['community' => $community->slug, 'post' => $post->id]) }}"
                class="hover:underline"
                data-test="community-post-comments-link"
            >
                {{ $post->comments_count }} {{ \Illuminate\Support\Str::plural('comment', $post->comments_count) }}
            </a>
        </div>
    </div>
</article>
