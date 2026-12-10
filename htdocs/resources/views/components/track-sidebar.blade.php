{{--
    Track-page sidebar. Renders next to the
    comments list on the track page (and
    is small enough to also be re-used on
    the read view in the future if needed).

    Three blocks, top to bottom:

    1. Track stats card -- plays, likes,
       reposts, comments. Each row has a
       number and a "View all" link to the
       appropriate page.

    2. Artist stats mini-strip -- the
       owner's followers / following /
       tracks counts as a compact three-up
       grid. NO avatar, NO display name,
       NO follow button (the user said:
       "do not add this: Artist header
       card"). It's just the three numbers
       so the sidebar can show the artist
       at a glance without competing with
       the hero above the fold.

    3. Listeners-who-also-like -- up to
       three other artists whose tracks
       the current track's listeners
       have also liked. Falls back to a
       deterministic "other users with
       public tracks" pick if the join is
       empty (e.g. on a brand new track
       with no likes yet). The fallback
       keeps the sidebar from being
       empty in the common case.

    The whole component is wrapped in a
    single column on mobile (the entire
    sidebar sits below the comments
    list) and a 1/3-width right column
    on `lg:`. The sidebar collapses to
    the bottom of the page on smaller
    viewports so the comments list
    stays above the fold.
--}}

@props(['track', 'owner', 'stats', 'coverColors' => null, 'articles' => null, 'relatedTracks' => null])

{{--
    Cover-color tint. The track's cover image
    is sampled at upload time (see
    `App\\Support\\CoverColorExtractor`) and
    the resulting 4-color palette is stored
    on `tracks.cover_colors`. The hero uses
    these to paint a subtle gradient; we use
    the SAME palette here on the sidebar so
    the whole page feels like one image.

    A track with NO cover has no palette --
    the factory then paints the DEFAULT
    brand gradient (violet into rose, the
    logo's palette) so the sidebar stays
    tinted on every track page.

    The pattern mirrors the hero: the colors
    are bound via Alpine (`:style`) so the
    dark/light variants can switch in
    response to `$flux.dark` at runtime,
    just like the hero. The values travel as
    a JSON STRING (`colorsJson`) and are
    decoded by the `coverTint` factory: the
    expression language of the CSP-safe
    Alpine build knows no `JSON` global, so
    a `JSON.parse(...)` call in an attribute
    would fail.

    Opacities:
    - top stop   : 50% (0x7f) of color one
    - mid stop   : 35% (0x59) of color two
    - bottom stop: 25% (0x40) of color one
                   (NOT transparent -- a
                   solid tint so the
                   bottom of the card
                   stays tinted and
                   never falls through to
                   the page background)
    - border tint: 35% (0x59) of color one
                   so the card edge has a
                   clearly visible hue
                   rather than pure zinc

    The user said: "the gradient is to be
    derived from the track cover image
    when it is uploaded." The four colors
    in `$track->cover_colors` are derived
    from the cover's actual pixel
    clusters at upload time
    (`App\Support\CoverColorExtractor`)
    and stored to the JSON column. The
    `*_light` variants keep the cover's
    actual lightness and hue (used in
    dark mode), and the `*_dark`
    variants are the same colors
    darkened 40% so they stay visible on
    a white page bg (used in light
    mode). The gradient reflects the
    cover's actual colors -- a red
    cover produces a red-tinted
    gradient, a blue cover produces a
    blue-tinted gradient.

    The 50% / 35% / 25% alpha ramp is a
    moderate gradient that fades from
    clearly visible at the top to subtly
    present at the bottom.
--}}

<aside
    class="space-y-4 rounded-xl p-3 lg:sticky lg:top-4"
    data-test="track-sidebar"
    aria-label="{{ __('Track statistics') }}"
    x-data="coverTint({ colorsJson: @js(json_encode($coverColors ?? [])), withBorder: true })"
    :style="coverTintStyle"
    :data-has-cover-tint="hasCoverTint ? 'true' : 'false'"
>
    {{-- TRACK STATS CARD --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white/80 p-4 backdrop-blur-sm dark:border-zinc-700 dark:bg-zinc-900/70"
        data-test="track-sidebar-stats"
    >
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('Track stats') }}
        </h2>

        {{-- 2x2 grid: each stat is its own
             cell. The "View all" link for
             likes / reposts / comments lives
             under the count in the same
             cell so the link target is
             obviously attached to the
             number it describes. Plays has
             no link target (no "plays
             library"). --}}
        <dl
            class="grid grid-cols-2 gap-3 text-sm"
            data-test="track-sidebar-stats-grid"
        >
            <div
                class="rounded-md border border-zinc-100 p-3 dark:border-zinc-700"
                data-test="track-sidebar-plays"
            >
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Plays') }}</dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($stats['plays'] ?? 0) }}
                </dd>
            </div>

            <div
                class="rounded-md border border-zinc-100 p-3 dark:border-zinc-700"
                data-test="track-sidebar-likes"
            >
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">
                    <a
                        href="{{ route('library.likes') }}#track-{{ $track->id }}"
                        wire:navigate
                        class="hover:underline"
                    >
                        {{ __('Likes') }}
                    </a>
                </dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($stats['likes'] ?? 0) }}
                </dd>
            </div>

            <div
                class="rounded-md border border-zinc-100 p-3 dark:border-zinc-700"
                data-test="track-sidebar-reposts"
            >
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">
                    <a
                        href="{{ route('persona.show', ['persona' => $owner, 'tab' => 'reposts']) }}"
                        wire:navigate
                        class="hover:underline"
                    >
                        {{ __('Reposts') }}
                    </a>
                </dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($stats['reposts'] ?? 0) }}
                </dd>
            </div>

            <div
                class="rounded-md border border-zinc-100 p-3 dark:border-zinc-700"
                data-test="track-sidebar-comments"
            >
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">
                    <a
                        href="#comments"
                        class="hover:underline"
                        x-on:click="scrollToComments()"
                    >
                        {{ __('Comments') }}
                    </a>
                </dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($stats['comments'] ?? 0) }}
                </dd>
            </div>
        </dl>
    </section>

    {{-- ARTIST STATS MINI-STRIP --}}
    {{-- 3-column grid for the artist
         counts. NO avatar, NO name, NO
         follow button (per the user's
         instruction: "do not add this:
         Artist header card"). --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white/80 p-4 backdrop-blur-sm dark:border-zinc-700 dark:bg-zinc-900/70"
        data-test="track-sidebar-artist-stats"
    >
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('In numbers') }}
        </h2>

        <dl class="grid grid-cols-3 gap-2 text-center">
            <div data-test="track-sidebar-followers">
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Followers') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($owner->followers_count) }}
                </dd>
            </div>
            <div data-test="track-sidebar-following">
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Following') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($owner->following_count) }}
                </dd>
            </div>
            <div data-test="track-sidebar-tracks-count">
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                    {{ \App\Support\NumberFormatter::short($owner->tracks_count) }}
                </dd>
            </div>
        </dl>
    </section>

    {{-- RELATED TRACKS -- the tracks the artist linked
         to this one ("more from this artist"). The list
         is filtered through the policy on the server, so
         it holds exactly the tracks the viewer may open.

         Every row is the related track's COVER and its
         TITLE, and the "add to playlist" button opens the
         LAYOUT-LEVEL modal (the same one the track card's
         kebab menu opens) -- the dispatch lives in
         `resources/js/related-tracks.js`, because the
         CSP-safe build of Alpine can neither parse a
         function body in an inline expression nor resolve
         `window`. --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white/80 p-4 backdrop-blur-sm dark:border-zinc-700 dark:bg-zinc-900/70"
        x-data="relatedTracks"
        data-test="track-sidebar-related"
    >
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('Related tracks') }}
        </h2>

        @php($relatedList = collect($relatedTracks ?? []))
        @forelse ($relatedList as $related)
            <div
                class="group mb-2 flex items-center gap-2 last:mb-0"
                data-test="track-sidebar-related-row"
            >
                <a
                    href="{{ route('tracks.show', ['persona' => $related->persona->slug, 'track' => $related->slug]) }}"
                    wire:navigate
                    class="flex min-w-0 flex-1 items-center gap-2"
                    data-test="track-sidebar-related-link"
                >
                    @if ($related->cover_image_path)
                        <img
                            src="{{ $related->coverThumbUrl() }}"
                            alt=""
                            class="h-9 w-9 shrink-0 rounded object-cover"
                            data-test="track-sidebar-related-cover"
                        />
                    @else
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                            data-test="track-sidebar-related-cover-placeholder"
                        >
                            <flux:icon.musical-note class="h-4 w-4" />
                        </span>
                    @endif
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-zinc-900 group-hover:underline dark:text-zinc-100" data-test="track-sidebar-related-title">
                            {{ $related->title ?? __('Untitled track') }}
                        </span>
                        <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $related->persona->name }}
                        </span>
                    </span>
                </a>

                @auth
                    <button
                        type="button"
                        x-on:click="addToPlaylist({{ (int) $related->id }})"
                        class="shrink-0 rounded-md p-1 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        aria-label="{{ __('Add :title to a playlist', ['title' => $related->title]) }}"
                        title="{{ __('Add to playlist') }}"
                        data-test="track-sidebar-related-add-to-playlist"
                    >
                        <flux:icon.plus class="h-4 w-4" />
                    </button>
                @endauth
            </div>
        @empty
            <p class="text-xs text-zinc-500 dark:text-zinc-400" data-test="track-sidebar-related-empty">
                {{ __('No related tracks yet.') }}
            </p>
        @endforelse
    </section>

    {{-- ARTICLES -- the articles that reference this
         track ("are about this track"). The list is
         filtered through the policy on the server, so
         it holds exactly the articles the viewer may
         open. --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white/80 p-4 backdrop-blur-sm dark:border-zinc-700 dark:bg-zinc-900/70"
        data-test="track-sidebar-articles"
    >
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('Articles') }}
        </h2>

        @php($articleList = collect($articles ?? []))
        @forelse ($articleList as $article)
            <a
                href="{{ route('articles.show', ['persona' => $article->persona->slug, 'article' => $article->slug]) }}"
                wire:navigate
                class="group mb-2 block last:mb-0"
                data-test="track-sidebar-article"
                data-article-id="{{ $article->id }}"
            >
                <span class="block truncate text-sm font-medium text-zinc-900 group-hover:underline dark:text-zinc-100">
                    {{ $article->title ?? __('Untitled article') }}
                </span>
                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $article->persona->name }}
                    &middot;
                    <time datetime="{{ $article->created_at?->toIso8601String() }}" title="{{ $article->created_at?->format('j M Y, H:i') }}">
                        {{ $article->created_at?->diffForHumans() }}
                    </time>
                </span>
            </a>
        @empty
            <p class="text-xs text-zinc-500 dark:text-zinc-400" data-test="track-sidebar-articles-empty">
                {{ __('No articles about this track yet.') }}
            </p>
        @endforelse

        {{-- "Write an article about this track" -- ANYBODY may
             write about ANY track: the article is a piece of
             writing ABOUT the song, and the pinned track is a
             reference. The link carries the track id, so the
             editor opens with it pre-pinned. --}}
        @auth
            <a
                href="{{ route('articles.create', ['track' => $track->id]) }}"
                wire:navigate
                class="mt-3 inline-flex items-center gap-1.5 rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                data-test="track-sidebar-write-article"
            >
                <flux:icon.document-text class="h-3.5 w-3.5" />
                {{ __('Write an article about this track') }}
            </a>
        @endauth
    </section>
</aside>
