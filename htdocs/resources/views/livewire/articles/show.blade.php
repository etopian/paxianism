{{-- Public read view for an Article. The
     body_html is rendered to safe HTML on
     save (see `MarkdownRenderer` +
     `Article::boot()`) so this view just
     `echo`s the cached HTML.

     The content fills the WHOLE width of the
     page and sits in a PANEL -- a zinc
     surface with a hairline border and a
     shadow, the same treatment the service
     read view carries (and the same card the
     community post uses). The palette is the
     site's own -- zinc neutrals in both
     appearances. --}}

<div
    class="w-full space-y-6 rounded-xl border border-zinc-200 bg-zinc-50 p-5 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
    data-test="article-show"
>
    {{-- Article header --}}
    <header class="space-y-3" data-test="article-show-header">
        <h1 class="text-3xl font-bold sm:text-4xl" data-test="article-show-title">
            {{ $article->title ?? 'Untitled article' }}
        </h1>

        <div class="flex flex-wrap items-center gap-3 text-sm text-zinc-500 dark:text-zinc-400">
            <a
                href="{{ route('persona.show', $article->persona) }}"
                wire:navigate
                class="flex items-center gap-2 hover:underline"
                data-test="article-show-author-link"
            >
                @if ($article->persona->avatar_path)
                    <img
                        src="{{ \App\Support\StorageUrl::public($article->persona->avatar_path) }}?v={{ $article->persona->avatarVersion() }}"
                        alt="{{ $article->persona->name }}"
                        class="h-8 w-8 rounded-full object-cover"
                    />
                @else
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-rose-500 text-xs font-semibold text-white">
                        {{ mb_strtoupper(mb_substr($article->persona->name, 0, 1)) }}
                    </span>
                @endif
                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $article->persona->name }}</span>
            </a>
            <span aria-hidden="true">·</span>
            <time datetime="{{ $article->created_at->toIso8601String() }}" title="{{ $article->created_at->format('D, M j, Y H:i') }}">
                {{ $article->created_at->format('M j, Y') }}
            </time>
        </div>

        {{-- Action row: Repost + (owner) Edit --}}
        <div class="flex flex-wrap items-center gap-2" data-test="article-show-actions">
            @auth
                @if (! $this->isOwner)
                    <button
                        type="button"
                        wire:click="toggleRepost"
                        @class([
                            'inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition',
                            'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-300' => $this->viewerHasReposted,
                            'border-zinc-200 hover:bg-white dark:border-zinc-700 dark:hover:bg-zinc-700' => ! $this->viewerHasReposted,
                        ])
                        data-test="article-show-repost-button"
                        data-reposted="{{ $this->viewerHasReposted ? 'true' : 'false' }}"
                    >
                        @if ($this->viewerHasReposted)
                            <flux:icon.check class="h-4 w-4" />
                        @else
                            <flux:icon.arrow-path-rounded-square class="h-4 w-4" />
                        @endif
                        {{ $this->viewerHasReposted ? 'Reposted' : 'Repost' }}
                    </button>
                @endif

                @if ($this->isOwner)
                    <a
                        href="{{ route('articles.edit', $article) }}"
                        wire:navigate
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-white dark:border-zinc-700 dark:hover:bg-zinc-700"
                        data-test="article-show-edit-button"
                    >
                        Edit
                    </a>
                @endif
            @endauth
        </div>
    </header>

    {{-- Optional track player card embed.
         The user said: "if linked to a
         track (optional) then there
         should [be] a track player
         card on top of the article."
         Renders a small player card
         using the same
         `cardWaveform` Alpine factory
         the track cards use, so the
         global player picks up the
         track on click. --}}
    @if ($article->track !== null)
        <section
            class="rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900"
            data-test="article-track-embed"
        >
            <div
                x-data="cardWaveform({
                    trackId: {{ $article->track->id }},
                    peaksUrl: @js($article->track->peaksUrl()),
                    duration: {{ (int) ($article->track->duration_ms ?? 0) / 1000 }},
                    {{-- The played part of the waveform wears the
                         rose accent, like on the track card. --}}
                    twoTone: true,
                })"
                class="space-y-2"
                wire:ignore
            >
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        x-on:click="onPlayClick({
                            id: {{ $article->track->id }},
                            slug: @js($article->track->slug),
                            title: @js($article->track->title),
                            artist: @js($article->track->persona->name),
                            duration_ms: {{ (int) ($article->track->duration_ms ?? 0) }},
                        })"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-rose-500 text-white shadow-md transition hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2"
                        :aria-label="isLoading ? 'Loading {{ addslashes($article->track->title) }}' : (showPauseIcon ? 'Pause {{ addslashes($article->track->title) }}' : 'Play {{ addslashes($article->track->title) }}')"
                        :aria-pressed="showPauseIcon ? 'true' : 'false'"
                        :title="isLoading ? 'Loading' : (showPauseIcon ? 'Pause' : 'Play')"
                        data-test="article-track-embed-play"
                    >
                        <template x-if="isLoading">
                            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                        </template>
                        <template x-if="! isLoading && ! showPauseIcon">
                            <svg class="ml-0.5 h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M8 5v14l11-7z"/>
                            </svg>
                        </template>
                        <template x-if="! isLoading && showPauseIcon">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M6 4h4v16H6V4zm8 0h4v16h-4V4z"/>
                            </svg>
                        </template>
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            Pinned to
                        </p>
                        <a
                            href="{{ route('tracks.show', ['persona' => $article->track->persona->slug, 'track' => $article->track->slug]) }}"
                            wire:navigate
                            class="block truncate text-sm font-semibold text-zinc-900 hover:underline dark:text-zinc-100"
                            data-test="article-track-embed-title"
                        >
                            {{ $article->track->title }}
                        </a>
                    </div>
                </div>
                <div
                    class="h-10 w-full cursor-pointer"
                    x-ref="waveform"
                    data-test="article-track-embed-waveform"
                ></div>
            </div>
        </section>
    @endif

    {{-- Body. `body_html` is the
         cached rendered HTML from
         `league/commonmark`. The
         config in
         `MarkdownRenderer`
         sets `html_input: 'escape'`
         and `allow_unsafe_links:
         false` so the output is
         safe to `{!! ... !!}` into
         the page. The Tailwind
         `prose` class provides the
         typography styling; dark
         mode is via the
         `dark:prose-invert`
         modifier. --}}
    @if ($article->isImageOnly())
        {{-- Image-only articles: render
             the markdown HTML (which is
             just a sequence of <p><img></p>)
             inside a responsive grid.
             When the article has 3+ images,
             attach a click handler that
             opens the lightbox; the
             `data-article-gallery` attribute
             is the hook for the Alpine
             lightbox. The `articleGallery`
             Alpine factory
             (resources/js/player/article-gallery.js)
             walks the container's
             `<img>` children on init and
             wires each one to open a
             fullscreen overlay with
             prev / next / close. --}}
        <div
            class="prose prose-zinc max-w-none dark:prose-invert"
            data-test="article-body-image-only"
            data-article-gallery
            x-data="articleGallery()"
            x-init="init()"
        >
            {!! $article->body_html !!}
        </div>
    @else
        <div
            class="prose prose-zinc max-w-none dark:prose-invert"
            data-test="article-body"
        >
            {!! $article->body_html !!}
        </div>
    @endif
</div>
