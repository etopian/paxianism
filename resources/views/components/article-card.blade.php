{{-- Article card. Renders in the
     article list (user's articles tab,
     search results, etc.) as a row
     showing:

     - Cover image OR a typographic
       title card (when the article
       has no cover_image_path).
     - Title, excerpt, and metadata
       (author, posted at).
     - "Repost" button on the right
       (or "Reposted" state if the
       viewer has already reposted).
     - A small "Original by @user"
       pill on the top-left when the
       card is a repost (the viewer is
       seeing an article the
       $originalAuthor wrote, surfaced
       on the profile of $repostedBy).
     - "pinned to a track" badge if
       the article has a `track_id`.

     Click target: the title and
     excerpt link to the article read
     view. The Repost button is
     `<button>` (not `<a>`) and
     `@click.stop` so clicking it
     doesn't navigate. --}}

@php
    $articleUrl = route('articles.show', [
        'persona' => $article->persona->slug,
        'article' => $article->slug,
    ]);
    $isRepost = $repostedBy !== null;
    $hasCover = $article->cover_image_path !== null && $article->cover_image_path !== '';
@endphp

<article
    class="sound flex flex-col gap-3 rounded-lg border border-zinc-200 p-3 transition hover:border-zinc-300 hover:bg-zinc-50 sm:flex-row sm:gap-4 sm:p-4 dark:border-zinc-700 dark:hover:border-zinc-600 dark:hover:bg-zinc-800/50"
    data-test="article-card"
    data-article-id="{{ $article->id }}"
    @class(['opacity-90' => $isRepost])
>
    {{-- Cover / title block --}}
    <a
        href="{{ $articleUrl }}"
        wire:navigate
        class="flex shrink-0 items-center gap-3 sm:block"
        aria-label="{{ __('Read :title by :author', ['title' => $article->title ?? 'article', 'author' => $article->persona->name]) }}"
    >
        @if ($hasCover)
            <img
                src="{{ \App\Support\StorageUrl::public($article->cover_image_path) }}"
                alt="{{ $article->title ?? 'Article cover' }}"
                class="h-20 w-20 shrink-0 rounded object-cover sm:h-28 sm:w-28"
                data-test="article-card-cover"
            />
        @else
            <div
                class="flex h-20 w-20 shrink-0 items-center justify-center rounded bg-gradient-to-br from-rose-500 to-zinc-900 p-2 text-center text-[10px] font-semibold uppercase tracking-wide text-white sm:h-28 sm:w-28"
                data-test="article-card-cover-placeholder"
            >
                <span class="line-clamp-3 leading-tight">{{ $article->title ?? 'Article' }}</span>
            </div>
        @endif
    </a>

    {{-- Content --}}
    <div class="min-w-0 flex-1 space-y-2">
        {{-- Header: title + (optional) reposted-by pill --}}
        <header class="flex flex-wrap items-start gap-2" data-test="article-card-header">
            <div class="min-w-0 flex-1">
                <a
                    href="{{ $articleUrl }}"
                    wire:navigate
                    class="block truncate text-base font-semibold text-zinc-900 hover:underline sm:text-lg dark:text-zinc-100"
                    data-test="article-card-title"
                >
                    {{ $article->title ?? 'Untitled article' }}
                </a>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($isRepost)
                        <span data-test="article-card-repost-tag">
                            Reposted by
                            <a href="{{ route('persona.show', $repostedBy) }}" wire:navigate class="font-medium text-zinc-700 hover:underline dark:text-zinc-200">
                                {{ $repostedBy->name }}
                            </a>
                        </span>
                        <span aria-hidden="true" class="mx-1">·</span>
                        <span>
                            Original by
                            <a href="{{ route('persona.show', $originalAuthor) }}" wire:navigate class="font-medium text-zinc-700 hover:underline dark:text-zinc-200">
                                {{ $originalAuthor->name }}
                            </a>
                        </span>
                    @else
                        <span data-test="article-card-author">
                            By
                            <a href="{{ route('persona.show', $originalAuthor) }}" wire:navigate class="font-medium text-zinc-700 hover:underline dark:text-zinc-200">
                                {{ $originalAuthor->name }}
                            </a>
                        </span>
                    @endif
                    <span aria-hidden="true" class="mx-1">·</span>
                    <time datetime="{{ $article->created_at->toIso8601String() }}" title="{{ $article->created_at->format('D, M j, Y H:i') }}">
                        {{ $article->created_at->diffForHumans() }}
                    </time>
                </p>
            </div>
        </header>

        {{-- Excerpt --}}
        @if ($article->excerpt() !== '')
            <p
                class="line-clamp-2 text-sm text-zinc-700 dark:text-zinc-300"
                data-test="article-card-excerpt"
            >
                {{ $article->excerpt() }}
            </p>
        @endif

        {{-- Footer: badges + repost --}}
        <footer class="flex flex-wrap items-center gap-2 pt-1">
            @if ($article->track_id !== null && $article->track !== null)
                <span
                    class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                    data-test="article-card-track-pill"
                >
                    <svg class="h-3 w-3" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <path d="M9 9 10.5 3m0 6.553v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 1 1-.99-3.467l2.31-.66A2.25 2.25 0 0 0 10.5 9.553Zm0 0V2.25L6 5.25v10.303m0 0v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 0 1-.99-3.467l2.31-.66A2.25 2.25 0 0 0 6 15.553Z"/>
                    </svg>
                    <span>Track: {{ $article->track->title }}</span>
                </span>
            @endif

            @if ($article->isImageOnly())
                <span class="inline-flex items-center gap-1 rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300" data-test="article-card-image-only-pill">
                    {{ trans_choice('1 image|[2,*] :count images', count($article->imageUrls())) }}
                </span>
            @endif

            <span class="ml-auto inline-flex items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="inline-flex items-center gap-1" data-test="article-card-reposts-count">
                    <span class="tabular-nums">{{ $article->reposts_count }}</span>
                    <span>reposts</span>
                </span>

                @auth
                    @if (auth()->id() !== $originalAuthor->id)
                        <button
                            type="button"
                            wire:click="toggleRepost({{ $article->id }})"
                            @class([
                                'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium transition',
                                'bg-rose-500 text-white' => $viewerHasReposted,
                                'border border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800' => ! $viewerHasReposted,
                            ])
                            aria-label="{{ $viewerHasReposted ? 'Remove repost' : 'Repost to my profile' }}"
                            data-test="article-card-repost-button"
                            data-reposted="{{ $viewerHasReposted ? 'true' : 'false' }}"
                        >
                            {{ $viewerHasReposted ? 'Reposted' : 'Repost' }}
                        </button>
                    @endif
                @endauth
            </span>
        </footer>
    </div>
</article>
