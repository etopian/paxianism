{{-- Single community post page with the
     comment thread, reply form, and
     mod actions. Mounted at
     `/c/{community:slug}/post/{post:id}`.

     The layout is a 2-column grid on
     `lg:` screens (post on the left,
     community sidebar on the right) and
     a single column on mobile. The
     comment thread renders below the
     post body.

     The comment composer is at the
     bottom of the post; replies are
     inline below each parent comment.
     The reply form is toggled by
     `startReply($id)` /
     `cancelReply()` on the Livewire
     component. --}}

<div class="mx-auto w-full max-w-6xl space-y-6" data-test="community-post-show" data-post-id="{{ $post->id }}">
    <header class="space-y-2">
        <a
            href="{{ route('communities.show', ['community' => $community->slug]) }}"
            class="text-sm text-zinc-500 hover:underline dark:text-zinc-400"
        >
            c/{{ $community->slug }}
        </a>
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-post-show-title">
            {{ $post->title ?? 'Untitled post' }}
        </h1>
        <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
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
            <span>&middot;</span>
            <span>{{ $post->created_at->diffForHumans() }}</span>
        </div>
    </header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <main class="space-y-6 lg:col-span-3">
            <article class="flex gap-4 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-post-show-body">
                @php
                    // Look up the viewer's existing vote so the
                    // up/down arrows can be highlighted on first
                    // render. The relation is small (one row per
                    // post+user at most) and is also read by
                    // personaVote() in the arrows below.
                    $viewerVote = auth()->user() !== null
                        ? $post->personaVote(\App\Support\ActingPersona::current())
                        : null;
                @endphp
                <div class="flex flex-col items-center gap-1 text-xs" data-test="community-post-show-vote-controls">
                    @auth
                        <button
                            type="button"
                            wire:click="vote(1)"
                            @class([
                                'rounded p-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                                'text-rose-500' => $viewerVote === 1,
                                'text-zinc-400' => $viewerVote !== 1,
                            ])
                            aria-label="Upvote"
                            data-test="community-post-show-upvote"
                        ><flux:icon.arrow-up class="h-4 w-4" /></button>
                    @endauth

                    <span class="font-semibold" data-test="community-post-show-score">{{ $post->score }}</span>

                    @auth
                        <button
                            type="button"
                            wire:click="vote(-1)"
                            @class([
                                'rounded p-1 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                                'text-blue-500' => $viewerVote === -1,
                                'text-zinc-400' => $viewerVote !== -1,
                            ])
                            aria-label="Downvote"
                            data-test="community-post-show-downvote"
                        ><flux:icon.arrow-down class="h-4 w-4" /></button>
                    @endauth
                </div>

                <div class="min-w-0 flex-1">
                @if ($post->isRemoved())
                    <p class="italic text-zinc-500">[removed]</p>
                @else
                    @if ($post->kind === \App\Enums\CommunityPostKind::Image && $post->hasImage())
                        {{-- Image-kind post: render the
                             uploaded image above the
                             caption. The image is the
                             focus of the post, so it gets
                             a larger size than a typical
                             inline image; the caption
                             (if any) is rendered below.
                             `imageUrl()` returns a
                             path-relative URL with a
                             cache-busting `?v=` query
                             so replacing the image in a
                             future edit invalidates the
                             browser cache. --}}
                        <figure class="space-y-2" data-test="community-post-show-image-figure">
                            <img
                                src="{{ $post->imageUrl() }}"
                                alt="{{ $post->title ?? 'Post image' }}"
                                class="max-h-[640px] w-full rounded-md object-contain"
                                data-test="community-post-show-image"
                            >
                            @if ($post->body)
                                <figcaption class="text-sm text-zinc-700 dark:text-zinc-300" data-test="community-post-show-image-caption">
                                    {{ $post->body }}
                                </figcaption>
                            @endif
                        </figure>
                    @elseif ($post->body && $post->kind === \App\Enums\CommunityPostKind::Text)
                        {{--
                            The body is rendered as markdown, so it goes
                            through App\Support\MarkdownRenderer -- the
                            only safe markdown->HTML path in the app.
                            It escapes raw HTML (`html_input: escape`)
                            and strips `javascript:` links, so a post
                            body can never smuggle a script into the
                            page. `Str::markdown()` must NOT be used
                            here: league/commonmark's defaults keep
                            raw HTML and unsafe links.
                        --}}
                        <div class="prose dark:prose-invert max-w-none">
                            {!! app(\App\Support\MarkdownRenderer::class)->render($post->body) !!}
                        </div>
                    @elseif ($post->kind === \App\Enums\CommunityPostKind::Link)
                        <a
                            href="{{ $post->link_url }}"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            class="break-all text-rose-500 hover:text-rose-600"
                        >
                            {{ $post->link_url }}
                        </a>
                    @elseif ($post->body)
                        <p class="text-zinc-700 dark:text-zinc-300">{{ $post->body }}</p>
                    @endif

                    @php
                        // Inline music card when a track is pinned
                        // to this post. The relation is eager-loaded
                        // on the post show page (see Show.php) so
                        // $post->pinnedTrack is pre-populated and
                        // this lookup is a no-op.
                        $pinnedTrack = $post->pinned_track_id
                            ? ($post->relationLoaded('pinnedTrack')
                                ? $post->pinnedTrack
                                : $post->pinnedTrack()->with('persona')->first())
                            : null;
                    @endphp
                    @if ($pinnedTrack)
                        <x-community-track-card :track="$pinnedTrack" />
                    @endif
                @endif

                @auth
                    @if ($post->persona->isManagedBy(auth()->user()) || $community->userIsMod(auth()->user()))
                        <div class="mt-4 flex justify-end">
                            <button
                                type="button"
                                wire:click="deletePost"
                                wire:confirm="Delete this post? This cannot be undone."
                                class="inline-flex items-center gap-1 text-xs text-red-500 hover:text-red-600"
                                data-test="community-post-show-delete"
                            >
                                <flux:icon.trash class="h-3.5 w-3.5" />
                                {{ __('Delete') }}
                            </button>
                        </div>
                    @endif
                @endauth
                </div>
            </article>

            <section class="space-y-3" data-test="community-post-show-comments">
                <x-section-heading icon="chat-bubble-left-right">
                    {{ $post->comments_count }} {{ \Illuminate\Support\Str::plural('comment', $post->comments_count) }}
                </x-section-heading>

                @auth
                    @if (! $community->userIsBanned(auth()->user()) && $community->allowComments() && ! $post->is_locked)
                        <form wire:submit="postComment" class="space-y-2 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-post-show-comment-form">
                            <textarea
                                wire:model="newCommentBody"
                                rows="3"
                                maxlength="2000"
                                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                                placeholder="Add a comment..."
                                data-test="community-post-show-comment-input"
                            ></textarea>
                            @error('newCommentBody')
                                <p class="text-sm text-red-600">{{ $message }}</p>
                            @enderror
                            <div class="flex justify-end">
                                <button
                                    type="submit"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-600"
                                    data-test="community-post-show-comment-submit"
                                >
                                    <flux:icon.chat-bubble-left class="h-4 w-4" />
                                    {{ __('Comment') }}
                                </button>
                            </div>
                        </form>
                    @endif
                @endauth

                @if ($comments->isEmpty())
                    <p class="text-sm italic text-zinc-500" data-test="community-post-show-no-comments">No comments yet.</p>
                @else
                    <div class="space-y-3">
                        @foreach ($comments as $comment)
                            <x-community-comment :comment="$comment" :post="$post" :community="$community" :replyToCommentId="$replyToCommentId" />
                        @endforeach
                    </div>
                @endif
            </section>
        </main>

        <aside class="space-y-4 lg:col-span-1" data-test="community-post-show-sidebar">
            <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">About this community</h2>
                <p class="mt-2 text-sm">
                    <a
                        href="{{ route('communities.show', ['community' => $community->slug]) }}"
                        class="font-semibold hover:underline"
                    >c/{{ $community->slug }}</a>
                </p>
                @if ($community->description)
                    <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">{{ $community->description }}</p>
                @endif
                <p class="mt-2 text-xs text-zinc-500">{{ number_format($community->subscribers_count) }} subscribers</p>
            </div>
        </aside>
    </div>
</div>
