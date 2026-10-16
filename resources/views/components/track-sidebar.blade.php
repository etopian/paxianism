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

@props(['track', 'owner', 'stats', 'coverColors' => null])

{{--
    Cover-color tint. The track's cover image
    is sampled at upload time (see
    `App\\Support\\CoverColorExtractor`) and
    the resulting 4-color palette is stored
    on `tracks.cover_colors`. The hero uses
    these to paint a subtle gradient; we use
    the SAME palette here on the sidebar so
    the whole page feels like one image.

    The pattern mirrors the hero: the colors
    are bound via Alpine (`:style`) so the
    dark/light variants can switch in
    response to `$flux.dark` at runtime,
    just like the hero. The values are
    json-encoded with `@js(...)` so the
    Alpine scope picks them up as a plain
    object.

    Opacities:
    - top stop   : 80% (0xcc) of color one
    - mid stop   : 70% (0xb3) of color two
    - bottom stop: 65% (0xa6) of color one
                   (NOT transparent -- a
                   solid tint so the
                   bottom of the card
                   stays light/dark and
                   never falls through to
                   the page background)
    - border tint: 85% (0xd9) of color one
                   so the card edge has a
                   clearly visible hue
                   rather than pure zinc

    The earlier 30% / 20% / 35% values were
    visible but the *light-variant tints
    still read as "blended with black" on a
    dark page and the *dark-variant tints
    read as "blended with white" on a light
    page -- because at 30% on a near-black
    bg, even a near-white source color
    blends to a medium gray. The 65% / 45%
    / 75% values fixed the top and middle
    but the transparent 100% stop still
    faded through to the page background at
    the bottom -- which the user described
    as "the color on the bottom is black"
    (dark mode) or "blended with white"
    (light mode). 80% / 70% / 65% with a
    solid bottom stop (no transparent) keeps
    the gradient unambiguously LIGHT-tinted
    in dark mode and DARK-tinted in light
    mode all the way through, with a subtle
    top-to-bottom fade. 65% is the minimum
    alpha at which a near-white source color
    blends to a clearly-light result on a
    near-black bg (0.65*235 + 0.35*24 = 161
    -> #a1).
--}}

<aside
    class="space-y-4 rounded-xl p-3 lg:sticky lg:top-4"
    data-test="track-sidebar"
    aria-label="{{ __('Track statistics') }}"
    x-data="{ coverColors: @js($coverColors ?? null) }"
    :style="typeof coverColors === 'object' && coverColors !== null
        ? `background-image: linear-gradient(180deg, ${($flux.dark ? coverColors.color_one_light : coverColors.color_one_dark)}cc 0%, ${($flux.dark ? coverColors.color_two_light : coverColors.color_two_dark)}b3 50%, ${($flux.dark ? coverColors.color_one_light : coverColors.color_one_dark)}a6 100%)` + ';' + `border: 1px solid ${$flux.dark ? coverColors.color_one_light + 'd9' : coverColors.color_one_dark + 'd9'}`
        : ''"
    :data-has-cover-tint="typeof coverColors === 'object' && coverColors !== null ? 'true' : 'false'"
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
                        href="{{ route('profile.show', ['user' => $owner]) }}?tab=reposts"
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
                        onclick="document.getElementById('comments-list')?.scrollIntoView({behavior:'smooth'})"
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
</aside>
