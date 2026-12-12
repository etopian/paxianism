<div class="mx-auto w-full max-w-[1240px]">
    {{--
      PAGE LAYOUT -- 2-column grid on
      `lg:` viewports. The MAIN section
      (left, 8/12) holds the article
      (hero, comment composer, comments
      list) and the SIDEBAR (right, 4/12)
      holds the track + artist stats.
      Stacks to a single column on
      smaller viewports so the article
      stays above the fold.

      Why a page-level grid and not
      a 2-col inside the comments
      section: a page sidebar is the
      SoundCloud pattern -- it sits
      alongside the WHOLE track
      view, not just the comments.
      The user can scroll the
      comments and the stats stay
      visible in the right column.
    --}}
    <div
        class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:gap-8"
        data-test="track-page-grid"
    >
        <div class="min-w-0 lg:col-span-8" data-test="track-page-main">
    {{--
      Article wrapper uses the SAME `cardWaveform` Alpine
      factory that the SoundCloud-style track card uses.
      Three reasons:

      1. The waveform below is peaks-only (no audio fetch).
         The global player at the bottom of the layout is
         the only audio source; the track page's waveform
         is a visual mirror that follows the global
         player's `playerPosition` store, with click-to-seek
         dispatching a `seek-track` window event the global
         player picks up. Same contract as the card.

      2. The header play button uses `onPlayClick(...)` (a
         method on `cardWaveform`), which:
           - if THIS track is already the global player's
             current track, calls `player.togglePlay()` on
             the global player (pause / resume);
           - otherwise dispatches a `track-selected`
             window event with the track's id, slug, title,
             artist, duration_ms so the global player can
             start playback.

         This is the same one-button-toggles-play pattern
         the card uses. There is no second "Play on global
         player" button, no local play/pause, no second
         audio stream. ONE play button. (Previously the
         page had two: a local `play-button` bound to a
         page-local `trackPagePlayer` Alpine factory, and a
         separate `play-on-global-button`. Removed.)

      3. The `cardWaveform` factory is mounted on the
         outermost `x-data` so the header play button
         (above the waveform) and the waveform
         (with `x-ref="waveform"`) are in the same
         Alpine scope. `onPlayClick` and
         `onWaveformClick` both work without cross-scope
         method calls.

      The `trackId` / `peaksUrl` / `duration` config
      matches what the card passes; `duration` is in
      SECONDS (not ms) because WaveSurfer's
      `peaks: [...]` option + `duration: <seconds>` is
      the standard peaks-only config in WaveSurfer 8.

      `wire:ignore` is NOT on the article wrapper itself
      -- the article is a plain Livewire re-render
      target and there's no JS instance on it that would
      be destroyed by a re-render. The waveform wrapper
      below has `wire:ignore` so Livewire's morphdom
      doesn't touch the WaveSurfer canvas (which would
      reset the playhead and briefly blank the
      waveform).
    --}}
    <article
        x-data="cardWaveform({
            trackId: @js($track->id),
            peaksUrl: @js($peaksUrl),
            duration: {{ (int) ($track->duration_ms ?? 0) / 1000 }},
            {{--
              Cover colors are now read
              directly from the model
              columns
              (a single `cover_colors`
              JSON column holding
              `{ color_one_light,
              color_one_dark,
              color_two_light,
              color_two_dark }`),
              which are populated
              server-side at upload /
              update time by
              `Track::extractAndSaveCoverColors()`.
              Previously these were
              extracted client-side via the
              `colorthief` npm package; the
              extraction was moved server-side
              so the gradient renders
              immediately on first paint
              (no 1-2 second wait for the
              client-side color quantizer)
              and the colors are computed
              once per upload, not once per
              page view.

              The user asked: "now switch
              to 4 colors. 2 light colors
              for the dark mode. 2 dark
              versions of colors for light
              mode. also add a dark and
              light mode." We store FOUR
              hex strings (a light and dark
              derivative of each of the two
              real pixel clusters) and the
              hero gradient picks the right
              PAIR at render time based on
              the user's current appearance
              (`$flux.dark`). The light
              pair is mixed 60% toward
              white and reads against the
              dark page background; the
              dark pair is darkened 20%
              toward black and reads
              against the white page
              background. This way the
              gradient has enough contrast
              in BOTH modes -- the previous
              single-pair design was washed
              out in light mode (a light
              tint on a white background).

              The Alpine factory exposes
              `coverColors` as a property
              (initialised from the JS-side
              data below) and the hero's
              `:style` binding reads it.

              The colors travel as a JSON
              STRING (`coverColorsJson`): the
              expression language of the
              CSP-safe Alpine build knows no
              `JSON` global, so a
              `JSON.parse(...)` call in an
              attribute would fail -- and with
              it the whole scope (no waveform,
              no play button). The factory
              decodes the string.

              A track with no cover sends an
              EMPTY ARRAY (`[]`) -- NOT null
              (JSON has no undefined). The
              factory's `hasCoverColorSet`
              rejects arrays, so a cover-less
              track gets the DEFAULT brand
              gradient and brand bars instead
              of an invalid gradient and
              black bars.
            --}}
            coverColorsJson: @js(json_encode($track->hasCoverColors() ? $track->cover_colors : [])),
            {{--
              The track-page hero passes:
                - `showCursor: true` so the 1 px
                  vertical line at the current
                  playhead is visible (the
                  cursor is what makes the
                  "now playing" position
                  glanceable on a tall hero
                  waveform; the card grid
                  omits it).
                - `waveformHeight: 128` as the
                  canvas-height FALLBACK. The
                  real height is MEASURED from
                  the wrapper at init time
                  (`cardWaveform._setup()`),
                  because the wrapper's height
                  comes from rem utilities and
                  the app's root font size is
                  14px: `sm:h-32` resolves to
                  112px, NOT the 128px a 16px
                  root would give -- a
                  hard-coded height spilled the
                  bars out of the wrapper's
                  box. The value here only
                  matters for a container that
                  cannot be measured yet; it
                  still names the DESKTOP
                  intent (a hero-sized wave),
                  on mobile the wrapper
                  collapses to `h-24` and the
                  measured height follows it.
            --}}
            showCursor: true,
            waveformHeight: 128,
        })"
    >
        @php
            // Inline helper used by both the comment-row timestamp
            // pill and the waveform marker overlay (above). Kept at
            // the top of the article so both consumers can reach it
            // without re-defining. Promoted to App\Support if a
            // third caller shows up.
            $formatMs = static function (int $ms): string {
                $sec = intdiv($ms, 1000);
                return sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
            };
        @endphp

        {{--
          HERO — the whole top section wrapped in a
          single visual block (rounded card, subtle
          border, white background). Contains:

            - ROW 1: play / title / artist (left,
              8-col) + cover art (right, 4-col) in
              a 12-col Tailwind grid
            - ROW 2: action buttons
              (like / follow / edit / delete)
            - ROW 3: hero waveform + time display
            - ROW 4: comment composer

          The previous layout was a 2-column grid with
          the cover on the right. That made the
          waveform + actions feel like they belonged to
          a sidebar instead of the page's main story.
          This hero keeps the cover (the track's
          visual identity) as the lead element on the
          left, with the title / play / artist / tags /
          description filling the right, and the
          waveform / actions / composer below as
          equally-weighted sub-sections of the same
          card.

          ONE play button on the page:
          `data-test="header-play-button"`. It uses
          the same `onPlayClick` method as the card's
          play button, so the icon swaps between
          play / pause via the `<template x-if>`
          pattern (one icon in the DOM at a time, not
          `x-show` on two SVGs). The previous local
          `play-button` and `play-on-global-button`
          are gone -- the global player is the only
          audio source.

          The artist's avatar (the "profile image"
          the user asked about) is a small (32 px)
          circle next to the artist name in ROW 1.
          The cover is the track's visual identity;
          the avatar is the artist's identity. Both
          are in the hero.
        --}}
        <section
            class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900"
            {{--
              Bind the hero's background
              gradient to the colors
              extracted from the cover
              image by colorthief.

              Two important guards:

              1. `typeof coverColors !== 'undefined'`
                 wraps the check in a way
                 that doesn't throw a
                 ReferenceError if the
                 property isn't defined on
                 the Alpine data object.
                 (The bare `coverColors ?`
                 check WOULD throw
                 "ReferenceError: coverColors
                 is not defined" if the
                 factory ever ships without
                 the `coverColors: null`
                 initial state. We hit this
                 exact error once when an
                 old production bundle was
                 served to a browser that
                 already had the new Blade
                 template -- the
                 `cardWaveform` factory in
                 the bundle didn't have
                 `coverColors` as a field,
                 so Alpine's expression
                 evaluator threw before it
                 could evaluate the ternary.
                 `typeof` is the standard
                 guard: it returns
                 `'undefined'` for an
                 undeclared identifier
                 instead of throwing.)

              2. `coverColors` is also
                 checked for truthiness so
                 a null initial state
                 (before colorthief
                 resolves) doesn't
                 accidentally build a
                 gradient with `null` in
                 the URL.

              The `data-has-cover-tint`
              attribute flips between
              "true" and "false" based on
              the same guard, for stable
              server-render-time handles
              for tests / debugging.

              Opacities: 50% (0x7f) for
              the top stop, 35% (0x59)
              for the mid stop, 25%
              (0x40) for the bottom
              stop. The bottom stop is
              NOT transparent -- it's a
              solid *light-variant tint
              (in dark mode) or
              *dark-variant tint (in
              light mode) at 25% alpha,
              so the gradient stays
              tinted all the way to the
              bottom of the hero rather
              than fading through to the
              page background.

              The user said: "the
              gradient is to be derived
              from the track cover image
              when it is uploaded." The
              four colors in
              `$track->cover_colors` are
              derived from the cover's
              actual pixel clusters at
              upload time
              (`App\Support\CoverColorExtractor`)
              and stored to the JSON
              column. The `*_light`
              variants keep the cover's
              actual lightness and hue
              (used in dark mode), and
              the `*_dark` variants are
              the same colors darkened
              40% so they stay visible
              on a white page bg (used
              in light mode). The
              gradient reflects the
              cover's actual colors --
              a red cover produces a
              red-tinted gradient, a
              blue cover produces a
              blue-tinted gradient.

              The 50% / 35% / 25%
              alpha ramp is a moderate
              gradient that fades from
              clearly visible at the
              top to subtly present at
              the bottom. 50% on a
              zinc-900 dark page bg
              (#18181b) for a vivid red
              source (#ff0000) blends
              to ~#801414 -- a clearly
              visible dark red. 25% at
              the bottom blends to
              ~#420808 -- a subtle
              dark red that's still
              clearly tinted (not
              "black").
            --}}
            :style="coverTintStyle"
            :data-has-cover-tint="hasCoverTint ? 'true' : 'false'"
            data-test="track-page-hero"
        >
            {{--
              ROW 1 — Cover + Play/Title/Artist.

              12-column grid on `sm:` and up, single
              column (stacked) on mobile. The grid is
              split 8/4: the play / title / artist /
              description / tags content block lives in
              `sm:col-span-8` on the LEFT, and the cover
              image lives in `sm:col-span-4` on the
              RIGHT.

              Why an 8/4 grid (not the previous 2-col
              flex)?

              - The user asked: "move the cover
                image to the right side, it should
                use a tailwind grid probably 8-4
                grid."

              - The 8/4 split puts the eye on the
                content first (title is the most
                important piece of info, and it
                gets the wider column), with the
                cover as a visual anchor on the
                right. SoundCloud's track page
                layout follows the same split
                (wider content column, narrower
                cover column on the right).

              - The cover is `aspect-square w-full`
                inside its 4-col cell, so on
                desktop it fills 1/3 of the hero's
                width. On mobile it stacks below
                the content at full width with a
                12 rem (192 px) cap so it doesn't
                dominate the viewport.

              - `min-w-0` on the content cell is
                required for CSS grid (the default
                `min-width: auto` would let the
                title / artist row overflow the
                cell instead of truncating with
                the `truncate` utility).

              The DOM order is content-first,
              cover-second so screen readers
              announce the title (the most
              important info) before the cover
              (a visual decoration). The 8/4 grid
              placement puts the content on the
              left and the cover on the right
              without needing `order` utilities.

              Inside the content cell, the play
              button (circular, 56 px) sits next
              to the title so the eye lands on
              "play OR read" first, then the
              artist row (avatar + name + meta)
              below.
            --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-12 sm:items-start sm:gap-5">
                {{--
                  LEFT CELL — 8 of 12 columns.
                  Contains ALL the hero content:
                  play / title / artist /
                  description / tags (ROW 1),
                  action buttons (ROW 2),
                  hero waveform (ROW 3),
                  audio status banner, and
                  comment composer (ROW 4).

                  `min-w-0` is the standard CSS
                  grid dance to make `truncate`
                  work on the title / artist row.
                  `space-y-5` adds 1.25 rem
                  spacing between the four rows
                  (the same gap the previous
                  hero `<section>` used via its
                  own `space-y-5`; we moved the
                  spacing here because the hero
                  is now a grid wrapper, not a
                  vertical stack).

                  DOM order: this left cell is
                  FIRST, so screen readers
                  announce the title (the most
                  important info) before the
                  cover (a visual decoration).
                --}}
                <div class="min-w-0 space-y-5 sm:col-span-8">
                    {{--
                      ROW 1 — Play / Title / Artist /
                      Description / Tags.

                      This block was previously
                      part of the hero's first
                      row alongside the cover
                      image. Now the cover lives
                      in a separate right column
                      that spans the full hero
                      height, and the title /
                      play / artist / description
                      / tags content is just the
                      first of four rows stacked
                      in the LEFT cell.
                    --}}
                    <div class="flex items-start gap-4">
                        <button
                            type="button"
                            x-on:click="onPlayClick({
                                id: @js($track->id),
                                slug: @js($track->slug),
                                title: @js($track->title),
                                artist: @js($track->persona->name),
                                duration_ms: @js($track->duration_ms),
                                cover_url: @js($track->coverThumbUrl()),
                                stream_key: @js($track->stream_key),
audio_file_url: @js($track->audioFileUrl()),
                                is_public: @js($track->is_public),
                            })"
                            class="mt-1 flex h-[4.667rem] w-[4.667rem] shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white shadow-md transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-500 focus-visible:ring-offset-2 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                            :aria-label="isLoading ? @js(__('Loading :title', ['title' => $track->title])) : (showPauseIcon ? @js(__('Pause :title', ['title' => $track->title])) : @js(__('Play :title', ['title' => $track->title])))"
                            :aria-pressed="showPauseIcon ? 'true' : 'false'"
                            aria-label="{{ __('Play :title', ['title' => $track->title]) }}"
                            :title="isLoading ? @js(__('Loading')) : (showPauseIcon ? @js(__('Pause')) : @js(__('Play')))"
                            data-test="header-play-button"
                        >
                            {{-- ONE icon in the DOM at a time:
                                 play triangle when the track is
                                 not the global player's current
                                 track (or the global player is
                                 paused), pause bars when it IS
                                 the current track AND the global
                                 player is actively playing. The
                                 `<template x-if>` swap avoids the
                                 first-paint flash that two
                                 `x-show` SVGs would have.

                                 The user asked for the play
                                 button to be 1/3 smaller and
                                 sized in rem. The button is
                                 4.667rem (7rem * 2/3 = 4.667rem,
                                 which is the closest 1/3
                                 reduction of 7rem). The icon
                                 inside is 2rem
                                 (3rem * 2/3). --}}
                            <template x-if="isLoading">
                                <svg class="h-8 w-8 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                            </template>
                            <template x-if="! isLoading && ! showPauseIcon">
                                <svg class="ml-1 h-8 w-8" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M8 5v14l11-7z"/>
                                </svg>
                            </template>
                            <template x-if="! isLoading && showPauseIcon">
                                <svg class="h-8 w-8" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                                </svg>
                            </template>
                        </button>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <h1 class="truncate text-2xl font-semibold leading-tight sm:text-3xl" title="{{ $track->title }}">{{ $track->title }}</h1>
                                @if ($track->is_explicit)
                                    <span
                                        class="shrink-0 rounded bg-zinc-800 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white dark:bg-zinc-200 dark:text-zinc-900"
                                        data-test="track-explicit-badge"
                                    >{{ __('Explicit') }}</span>
                                @endif
                            </div>

                            {{--
                              Artist row: the artist's
                              avatar (32 px circle) is
                              the "profile image" the
                              hero shows next to the
                              artist's name. Clicking
                              either the avatar or
                              the name navigates to
                              the artist's profile
                              page. The avatar
                              inherits the same
                              `wire:navigate` SPA
                              navigation as the
                              name link.
                            --}}
                            <div class="mt-2 flex items-center gap-2">
                                <a
                                    href="/p/{{ $track->persona->slug }}"
                                    class="shrink-0"
                                    aria-label="{{ __('View :name\'s profile', ['name' => $track->persona->name]) }}"
                                    wire:navigate
                                    data-test="track-artist-avatar-link"
                                >
                                    @if ($track->persona->avatar_path)
                                        <img
                                            src="{{ \App\Support\StorageUrl::public($track->persona->avatar_path, $track->persona->avatarVersion()) }}"
                                            alt="{{ $track->persona->name }}"
                                            class="h-8 w-8 rounded-full object-cover"
                                            data-test="track-artist-avatar-image"
                                        />
                                    @else
                                        <span
                                            class="flex h-8 w-8 items-center justify-center rounded-full bg-rose-500 text-xs font-semibold text-white"
                                            aria-hidden="true"
                                            data-test="track-artist-avatar-initials"
                                        >{{ $track->persona->initials() }}</span>
                                    @endif
                                </a>
                                <p class="min-w-0 truncate text-sm text-zinc-500 dark:text-zinc-400">
                                    {{-- The artist's name is a LINK: the
                                         little chain glyph IN FRONT of it
                                         says so, so a visitor does not
                                         have to guess that the name
                                         opens the profile. The icon is
                                         decorative -- the accessible name
                                         is the artist's name itself. --}}
                                    <a
                                        href="/p/{{ $track->persona->slug }}"
                                        class="inline-flex items-center gap-1 font-medium text-zinc-900 underline dark:text-zinc-100"
                                        wire:navigate
                                        data-test="track-artist-link"
                                    >
                                        <flux:icon.link class="h-3.5 w-3.5 shrink-0 text-zinc-400 dark:text-zinc-500" data-test="track-artist-icon" />
                                        <span class="truncate">{{ $track->displayArtist() }}</span>
                                    </a>
                                    @if ($track->primaryGenre)
                                        ·
                                        <span data-test="track-genre">{{ $track->primaryGenre->name }}</span>
                                    @endif
                                    @if (! empty($track->tags))
                                        ·
                                        <a href="/tags/{{ $track->tags[0] }}" class="underline" wire:navigate>{{ $track->tags[0] }}</a>
                                    @endif
                                    · {{ $track->created_at->diffForHumans() }}
                                </p>
                            </div>
                        </div>
                    </div>

                    @if (! empty($track->tags))
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach ($track->tags as $tag)
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">#{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if ($track->trackLicense()->isCreativeCommons() || $track->purchase_url)
                        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400" data-test="track-license-row">
                            @if ($track->trackLicense()->isCreativeCommons())
                                <span data-test="track-license">{{ $track->trackLicense()->label() }}</span>
                            @endif
                            @if ($track->purchase_url)
                                <a
                                    href="{{ $track->purchase_url }}"
                                    rel="noopener noreferrer nofollow"
                                    target="_blank"
                                    class="font-medium text-rose-600 underline dark:text-rose-400"
                                    data-test="track-purchase-link"
                                >{{ __('Buy this track') }}</a>
                            @endif
                        </div>
                    @endif

                {{--
                  Cover cell — 4 of 12 columns, on
                  the right side of the hero.

                  The cover image is
                  `aspect-square w-full` so it
                  fills its 4-col cell on
                  desktop AND the single column
                  on mobile -- on a phone the
                  cover is FULL WIDTH (the art
                  is the page's anchor, a
                  thumbnail-sized square in
                  the corner looked lost). The
                  placeholder uses the same
                  treatment for visual
                  consistency.

                  The previous layout had the
                  cover on the left at
                  `h-48 w-48` (192 px). This
                  8/4 grid makes the cover
                  responsive — on a wide
                  hero (max-w-3xl or wider)
                  the cover is ~280-340 px
                  on the right, which gives
                  the hero more visual
                  weight than the old
                  fixed-size left cover.

                  `min-w-0` on the cover cell
                  prevents the cover image's
                  intrinsic width from
                  blowing out the grid cell.

                  NOTE: the cover cell is no
                  longer here. It now lives
                  in the RIGHT column of the
                  outer grid, BELOW the
                  comment composer, so it
                  spans the full height of
                  the left content column.
                  See the right cell comment
                  near the end of the hero.
                --}}

            {{--
              ROW 2 — Action row.

              SoundCloud-style: like, follow,
              edit, delete. The action row is part
              of the hero (not below it) so the user
              has all the primary affordances in one
              place. The `flex-wrap` lets the buttons
              wrap to a second line on narrow viewports
              without overflowing.
            --}}
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @if (auth()->id() === null)
                        {{-- A guest gets the "sign in to continue" modal
                             instead of a like that does nothing. --}}
                        data-auth-required="like"
                    @else
                        wire:click="toggleLike"
                    @endif
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    data-test="like-button"
                >
                    @php
                        $liked = \App\Support\ActingPersona::id() !== null && $track->likes()->where('persona_id', \App\Support\ActingPersona::id())->exists();
                    @endphp
                    <flux:icon.heart class="h-4 w-4 {{ $liked ? 'text-rose-500' : 'text-zinc-400' }}" />
                    <span>{{ $track->likes_count }}</span>
                </button>

                @if (! $isOwner)
                    <button
                        type="button"
                        @if (auth()->id() === null)
                            {{-- A guest gets the "sign in to continue"
                                 modal instead of a follow that does
                                 nothing. --}}
                            data-auth-required="follow"
                        @else
                            wire:click="toggleFollow"
                        @endif
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="follow-button"
                    >
                        @php
                            $following = $authId !== null
                                && \App\Support\ActingPersona::id() !== null && $track->persona->followers()->where('follower_persona_id', \App\Support\ActingPersona::id())->exists();
                        @endphp
                        @if ($following)
                            <flux:icon.check class="h-4 w-4" />
                        @else
                            <flux:icon.plus class="h-4 w-4" />
                        @endif
                        <span>{{ $following ? __('Following') : __('Follow') }}</span>
                        <span class="text-zinc-500">·</span>
                        <span>{{ $track->persona->followers_count }}</span>
                    </button>
                @endif

                {{-- Lyrics. Opens the layout-level lyrics modal
                     (the track's lyrics are public, like its
                     description). The modal is mounted once per
                     layout so the button works from the track page
                     AND from any track card. --}}
                <button
                    type="button"
                    x-on:click="$dispatch('show-track-lyrics', { id: @js($track->id) })"
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    data-test="lyrics-button"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 5h16M4 10h10M4 15h13M4 20h8"/>
                    </svg>
                    <span>{{ __('Lyrics') }}</span>
                </button>

                {{-- Share. Opens the layout-level share modal
                     (the track's public link + the per-network
                     share targets). Only public tracks can be
                     shared -- a private track's page is not
                     reachable by anyone else. --}}
                @if ($track->is_public)
                    <button
                        type="button"
                        x-on:click="$dispatch('show-track-share', { id: @js($track->id) })"
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="share-button"
                    >
                        <x-share-nodes-icon class="h-3.5 w-3.5" />
                        <span>{{ __('Share') }}</span>
                    </button>
                @endif

                @if ($isOwner)
                    <a
                        href="{{ route('articles.create', ['track' => $track->id]) }}"
                        wire:navigate
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="write-article-about-track-button"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span>{{ __('Write article') }}</span>
                    </a>
                    <button
                        type="button"
                        wire:click="openEditModal"
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="edit-track-button"
                    >
                        <flux:icon.pencil-square class="h-4 w-4" />
                        {{ __('Edit') }}
                    </button>

                    {{-- Replace the recording. The track keeps
                         everything else (title, artwork, tags,
                         comments, likes) -- only the audio file is
                         swapped, and the waveform is rebuilt in
                         the background. Needs the
                         `reupload-tracks` permission (the
                         `artist` role holds it). --}}
                    @if ($canReplaceAudio)
                        <button
                            type="button"
                            wire:click="openAudioModal"
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="replace-audio-button"
                        >
                            <flux:icon.arrow-up-tray class="h-4 w-4" />
                            {{ __('Replace audio') }}
                        </button>
                    @endif

                    {{-- The audience: WHO listened to this track.
                         The artist sees the aggregates (the plays,
                         the countries, the sources) -- never a
                         listener. --}}
                    <a
                        href="{{ route('tracks.stats', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
                        wire:navigate
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="track-stats-link"
                    >
                        <flux:icon.chart-bar class="h-4 w-4" />
                        {{ __('Stats') }}
                    </a>

                    <button
                        type="button"
                        wire:click="deleteTrack"
                        wire:confirm="{{ __('Delete this track? This cannot be undone.') }}"
                        class="inline-flex items-center gap-1.5 rounded-md border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950"
                        data-test="delete-track-button"
                    >
                        <flux:icon.trash class="h-4 w-4" />
                        {{ __('Delete') }}
                    </button>
                @endif
            </div>

            {{--
              ROW 3 — Hero waveform.

              Same peaks-only WaveSurfer as the
              card, with the extra hero config
              (`showCursor: true`,
              `waveformHeight: 128` as the
              canvas-height fallback -- the
              real height is measured from
              the wrapper, whose rem height
              resolves against the 14px root
              font size,
              `coverImageUrl: ...`). The
              waveform wrapper has `wire:ignore`
              + `wire:key` so Livewire's
              morphdom doesn't touch the
              WaveSurfer canvas (a re-render
              would reset the playhead and
              briefly blank the bars).

              The time display sits to the
              right of the waveform. On
              mobile (below `sm:`) the time
              display drops below the
              waveform via `flex-col
              sm:flex-row` (note: the
              container stays flex-row on
              sm+ to keep the time column
              to the right).
            --}}
            <section
                class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                data-test="track-page-waveform-section"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-stretch sm:gap-3"
                    data-test="track-page-waveform-row"
                >
                    <div
                        class="relative min-w-0 flex-1"
                        wire:ignore
                        wire:key="track-page-waveform-{{ $track->id }}"
                    >
                        <div
                            x-on:click="onWaveformClick($event)"
                            class="h-24 w-full cursor-pointer sm:h-32"
                            data-test="track-page-waveform"
                            data-track-id="{{ $track->id }}"
                        >
                            <div
                                x-ref="waveform"
                                class="h-full w-full"
                                data-test="track-waveform-preview"
                            ></div>
                        </div>
                        <div
                            x-show="loadFailed"
                            x-cloak
                            class="mt-2 h-1 w-full rounded-full bg-zinc-200 dark:bg-zinc-700"
                            aria-hidden="true"
                        ></div>

                        @if ($track->isProcessed() && ($track->duration_ms ?? 0) > 0 && ! empty($this->commentMarkers))
                            {{--
                              Waveform comment markers.

                              For every comment with a non-null timestamp,
                              render a small (24 px) circular avatar at the
                              corresponding position on the waveform. The
                              position is computed as
                              `timestamp_ms / duration_ms * 100%` and
                              offset by `-50%` so the centre of the avatar
                              lines up with the timestamp, not its top-left.

                              Clicking a marker dispatches the same
                              `seek-track` window event the global player
                              listens for. The `seek-track` event
                              payload (`{ trackId, positionMs }`) is
                              identical to the comment-row timestamp pill
                              payload, so the two UX paths share one
                              listener (`global-player.js`).

                              The overlay sits ABOVE the waveform wrapper
                              but is `pointer-events: none` by default
                              (so empty space falls through to
                              `onWaveformClick` and seeks the global
                              player). Each marker button is
                              `pointer-events: auto` so the click is
                              captured by the marker, not the waveform.

                              The wrapper has `z-10` so the markers
                              stay above the WaveSurfer canvas.

                              The overlay's height matches the
                              waveform wrapper's responsive height
                              (h-24 / sm:h-32) so the markers stay
                              centered on the bars at every
                              breakpoint.

                              Sorted ascending by `timestamp_ms` so the
                              query's index-only path is used (see
                              `commentMarkers()` on the Livewire component
                              for the index story).
                            --}}
                            <div
                                class="pointer-events-none absolute inset-x-0 top-0 z-10 h-24 sm:h-32"
                                data-test="comment-markers-overlay"
                            >
                                @foreach ($this->commentMarkers as $marker)
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('seek-track', { trackId: {{ (int) $track->id }}, positionMs: {{ (int) $marker['timestamp_ms'] }} })"
                                        class="pointer-events-auto absolute top-0 -translate-x-1/2 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-zinc-900"
                                        style="left: {{ number_format(((int) $marker['timestamp_ms'] / (int) $track->duration_ms) * 100, 4, '.', '') }}%"
                                        aria-label="{{ __('Jump to :name’s comment at :time', ['name' => $marker['name'], 'time' => $formatMs((int) $marker['timestamp_ms'])]) }}"
                                        data-test="comment-marker"
                                    >
                                        @if (! empty($marker['avatar_path']))
                                            <img
                                                src="{{ \App\Support\StorageUrl::public($marker['avatar_path']) }}"
                                                alt=""
                                                class="h-6 w-6 rounded-full border-2 border-white object-cover shadow-sm dark:border-zinc-900"
                                                loading="lazy"
                                            />
                                        @else
                                            <span
                                                class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-white bg-rose-500 text-[10px] font-semibold text-white shadow-sm dark:border-zinc-900"
                                                aria-hidden="true"
                                            >{{ $marker['initials'] }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{--
                      Time display. Two labels stacked
                      vertically, right-aligned on
                      `sm:` and up, in a 56 px column
                      so the wave has the rest of the
                      row to itself. On mobile the
                      time display drops below the
                      waveform in a horizontal row
                      (elapsed on the left, total on
                      the right) so the 56 px column
                      doesn't waste vertical space.

                      The elapsed time is bound to
                      the shared `playerPosition`
                      store (same source the global
                      player bar reads from), so
                      this stays in sync without a
                      Livewire roundtrip. The total
                      time is the track's duration
                      in mm:ss, computed
                      server-side.

                      `tabular-nums` keeps the
                      digits at a consistent width
                      so the numbers don't shift as
                      the elapsed time changes.
                    --}}
                    <div
                        class="flex w-full shrink-0 flex-row items-center justify-between gap-3 text-left tabular-nums sm:w-14 sm:flex-col sm:justify-between sm:text-right"
                        data-test="track-page-time-display"
                    >
                        <div
                            class="text-base font-medium text-zinc-900 dark:text-zinc-100"
                            data-test="track-page-elapsed-time"
                        ><span x-text="formatTime(store ? store.positionMs / 1000 : 0)">{{ $formatMs(0) }}</span></div>
                        <div
                            class="text-xs text-zinc-500 dark:text-zinc-400"
                            data-test="track-page-total-time"
                        >{{ $formatMs((int) ($track->duration_ms ?? 0)) }}</div>
                    </div>
                </div>

                @if (! $track->isProcessed())
                    {{-- The live update: `TrackProcessed` (fired by the
                         processing job on this track's PRIVATE channel)
                         lands here and the page re-renders itself -- the
                         waveform, the duration and this notice all appear
                         without a reload. --}}
                    <p
                        class="mt-2 text-xs text-amber-700 dark:text-amber-300"
                        data-test="track-page-processing-notice"
                        x-on:track-processed.window="$wire.$refresh()"
                    >
                        {{ __('Still processing — waveform will appear once finished.') }}
                    </p>
                @endif

                {{-- The BROADCAST SUBSCRIPTION -- the marker the JS
                     listener looks for (`resources/js/broadcast/
                     track-processing.js`). It is rendered for the
                     persona's managers on EVERY track page, not only
                     on a processing one: the "replace the audio" flow
                     sends the track back into the processing state
                     (the waveform belongs to the OLD file), and the
                     page has to hear the job's `TrackProcessed` to
                     swap in the new waveform. Without the marker on a
                     fully processed track, the replacement left the
                     page showing the OLD duration and the OLD
                     waveform until a manual reload.

                     A guest never sees it, so a guest never opens the
                     socket (the channel is gated by
                     `TrackPolicy::broadcast` -- the persona's
                     managers -- anyway). --}}
                @if ($isOwner)
                    <span
                        class="hidden"
                        data-broadcast-track="{{ $track->id }}"
                        x-on:track-processed.window="$wire.$refresh()"
                        aria-hidden="true"
                    ></span>
                @endif
            </section>

            @if ($track->description)
                {{-- DESCRIPTION — under the waveform.

                     The description is user-supplied MARKDOWN,
                     rendered through `Track::descriptionHtml()`
                     (MarkdownRenderer -- the sanctioned markdown
                     path: raw HTML is escaped, unsafe links are
                     stripped) and styled with the typography
                     plugin's `prose` classes. `max-w-none` lets
                     it fill the column (prose caps at 65ch by
                     default); `dark:prose-invert` keeps it
                     readable in dark mode.

                     It used to sit right under the artist row;
                     it moved BELOW the waveform so the play /
                     title / artist block flows straight into
                     the actions and the wave. --}}
                <div
                    class="prose prose-sm prose-zinc mt-3 max-w-none dark:prose-invert"
                    data-test="track-description"
                >{!! $track->descriptionHtml() !!}</div>
            @endif

            {{-- AUDIO STATUS banner — sits inside the
                 hero so the user sees it immediately
                 when the track has a problem (audio
                 file missing on disk, processing
                 stuck). Renders only when
                 `$audioIsMissing || $isStuckProcessing`
                 is true; otherwise this block is
                 empty and contributes no height. --}}
            @if ($audioIsMissing || $isStuckProcessing)
                <div
                    class="rounded-md border p-3 text-sm {{ $audioIsMissing ? 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200' : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200' }}"
                    role="alert"
                    data-test="track-needs-attention-banner"
                >
                    <p class="font-medium">
                        @if ($audioIsMissing)
                            {{ __('Audio unavailable') }}
                        @else
                            {{ __('Still processing…') }}
                        @endif
                    </p>
                    <p class="mt-1 text-xs">
                        @if ($audioIsMissing)
                            {{ __('We can’t play this track — its audio never reached our servers. Nothing else is lost: the title, the artwork and the details are all still here.') }}
                            @if ($isOwner && $canReplaceAudio)
                                {{ __('Upload the recording again and the track will be playable in a moment.') }}
                            @elseif ($isOwner)
                                {{ __('Ask the artist to upload the recording again.') }}
                            @endif
                        @else
                            {{ __('This track is still being processed in the background. If it doesn’t finish in a few seconds, you can retry processing or delete the track and re-upload.') }}
                        @endif
                    </p>

                    @if ($isOwner)
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            @if ($isStuckProcessing)
                                <button
                                    type="button"
                                    wire:click="retryProcessing"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-amber-300 bg-white px-3 py-1.5 text-xs font-medium hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-950 dark:hover:bg-amber-900"
                                    data-test="retry-processing-button"
                                    wire:loading.attr="disabled"
                                    wire:target="retryProcessing"
                                >
                                    <flux:icon.arrow-path class="h-3.5 w-3.5" wire:loading.remove wire:target="retryProcessing" />
                                    <span wire:loading.remove wire:target="retryProcessing">{{ __('Retry processing') }}</span>
                                    <span wire:loading wire:target="retryProcessing">{{ __('Retrying…') }}</span>
                                </button>
                            @endif
                            @if ($audioIsMissing && $canReplaceAudio)
                                <button
                                    type="button"
                                    wire:click="openAudioModal"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-rose-300 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-300 dark:hover:bg-rose-900"
                                    data-test="banner-replace-audio-button"
                                >
                                    <flux:icon.arrow-up-tray class="h-3.5 w-3.5" />
                                    {{ __('Upload the recording again') }}
                                </button>
                            @endif
                            <button
                                type="button"
                                wire:click="deleteTrack"
                                wire:confirm="{{ __('Delete this track? This cannot be undone.') }}"
                                class="inline-flex items-center gap-1.5 rounded-md border border-rose-300 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-300 dark:hover:bg-rose-900"
                                data-test="banner-delete-track-button"
                            >
                                <flux:icon.trash class="h-3.5 w-3.5" />
                                {{ __('Delete this track') }}
                            </button>
                        </div>
                    @endif
                </div>
            @endif

            {{--
              ROW 4 — Comment composer.

              Part of the hero so the user can
              drop a comment without scrolling
              past the actions / waveform. The
              composer uses the same
              `commentComposer` Alpine factory
              the track page already had; the
              only thing that changed is its
              parent (the hero card instead of
              the left column of a 2-col grid).
            --}}
            <section class="space-y-2 pt-2" data-test="track-page-comment-composer-section">
                <x-section-heading icon="chat-bubble-left-right">{{ __('Comments') }} <span class="text-zinc-300">&middot;</span> <span class="text-zinc-300">{{ $track->comments_count }}</span></x-section-heading>

                @if (! $track->commentable)
                    {{-- The owner closed the comments on this track
                         (the "Allow people to comment on your track"
                         switch in the upload form). --}}
                    <p
                        class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400"
                        data-test="track-comments-closed"
                    >
                        {{ __('Comments are closed on this track.') }}
                    </p>
                @endif

                @auth
                    @if ($track->commentable)
                    {{--
                      Comment composer (Phase 7 — timestamp capture).

                      Alpine-bound, not pure Livewire. The reason this
                      uses `x-on:submit.prevent="submit()"` (Alpine) rather
                      than `wire:submit.prevent="postComment"` is that
                      we need access to the Alpine-local `ts` value at
                      submit time, and Livewire's `wire:` directives
                      only evaluate JS expressions in the *wire scope*
                      — they cannot see Alpine `x-data` properties.
                      A multi-statement expression such as
                      `wire:submit.prevent="captureTs(); $wire.postComment(ts)"`
                      was tried first; Livewire parses the value as
                      `<first-identifier>(<args>)`, treats
                      `captureTs` as the method name, and throws
                      `MethodNotFoundException` because `captureTs`
                      isn't a public method on the component — it's an
                      Alpine method on `commentComposer`. Pinning this
                      so a future reader doesn't try the same thing
                      again.

                      Flow now:
                        1. Alpine `x-on:submit.prevent="submit()"` fires
                           the form's submit event in the Alpine scope.
                        2. `submit()` calls `captureTs()` (Alpine
                           method on the same x-data) which reads
                           `Alpine.store('playerPosition')` and
                           captures the current `trackId` /
                           `positionMs` into `this.ts`.
                        3. `submit()` then calls
                           `this.$wire.postComment(ts)` — the
                           standard Alpine→Livewire bridge. Livewire
                           sees a regular `postComment` roundtrip and
                           the existing `wire:target="postComment"`
                           + `wire:loading.*` directives on the
                           submit button continue to drive the
                           "Post / Posting…" swap and disabled state
                           (those directives target the method by name,
                           not by trigger).
                        4. The server's `App\Livewire\Tracks\Show::
                           postComment(?int $timestampMs = null)`
                           forwards to `PostComment::post()` which
                           clamps `<= 0` to NULL — a brief out-of-range
                           wavesurfer reading can't poison the column.

                      Both the global player and the inline track-page
                      player write their `trackId` and `positionMs`
                      into the store on every wavesurfer `timeupdate`,
                      and the placeholder text reflects those values
                      reactively — so the user sees "Comment at 2:42"
                      while playback is on this track, and "Add a
                      comment…" otherwise (or before they hit Play).
                    --}}
                    <form
                        x-on:submit.prevent="submit()"
                        x-data="commentComposer({ trackId: @js((int) $track->id), minHeight: 48, maxHeight: 200, maxChars: 2000 })"
                        class="overflow-hidden rounded-lg border border-zinc-200 focus-within:border-zinc-400 focus-within:ring-1 focus-within:ring-zinc-400 dark:border-zinc-700 dark:focus-within:border-zinc-500 dark:focus-within:ring-zinc-500"
                        data-test="comment-composer"
                    >
                        {{-- Reply-mode header. Renders only
                             when `replyTarget` is non-null,
                             which means the user clicked
                             "Reply" on some comment. The
                             header shows who they're replying
                             to and a Cancel button that
                             returns the composer to top-level
                             mode. The `$this->replyTarget`
                             accessor (`#[Computed] replyTarget()`)
                             scopes the lookup to the current
                             track so a hand-crafted
                             replyToCommentId value can't pull
                             a comment from a different track
                             into the page. --}}
                        @if ($this->replyTarget)
                            <div
                                class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50 px-3 py-1.5 text-xs text-zinc-600 dark:border-zinc-700/60 dark:bg-zinc-800/40 dark:text-zinc-400"
                                data-test="comment-reply-header"
                            >
                                <span class="truncate">
                                    {{ __('Replying to') }}
                                    <a
                                        href="/p/{{ $this->replyTarget->persona->slug }}"
                                        class="font-medium text-rose-600 hover:underline dark:text-rose-400"
                                        wire:navigate
                                    >{{ '@' }}{{ $this->replyTarget->persona->slug }}</a>
                                </span>
                                <button
                                    type="button"
                                    wire:click="cancelReply"
                                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-white"
                                    data-test="comment-reply-cancel"
                                >
                                    <flux:icon.x-mark class="h-3 w-3" />
                                    {{ __('Cancel') }}
                                </button>
                            </div>
                        @endif
                        <div class="relative" data-test="comment-composer-textarea-wrap">
                            <textarea
                                wire:model.live.debounce.150ms="newCommentBody"
                                x-model="body"
                                x-ref="composer"
                                rows="2"
                                maxlength="2000"
                                x-init="expand()"
                                x-on:input="onInput()"
                                x-on:keydown="onComposerKeydown($event)"
                                :placeholder="placeholder"
                                aria-describedby="comment-composer-meta"
                                class="block w-full resize-none border-0 bg-transparent px-3 py-3 text-sm leading-6 text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-0 dark:bg-transparent dark:text-zinc-100 min-h-[48px] max-h-[200px]"
                                data-test="comment-composer-textarea"
                            ></textarea>

                            {{-- @ mention autocomplete dropdown.
                                 `x-show` is bound to the
                                 `suggestedUsers.length` getter
                                 so the dropdown only appears
                                 when there are results. The
                                 dropdown is positioned
                                 `absolute top-full` against
                                 the wrapping div, so it
                                 overlays the area below the
                                 textarea without pushing the
                                 composer footer down.

                                 The list is rendered as plain
                                 buttons (not <li><a>) so a
                                 mouse click triggers
                                 `selectMention()` without
                                 a form submit. The
                                 `mentionActiveIndex` state
                                 drives the highlighted row;
                                 ArrowUp/ArrowDown/Enter/
                                 Escape on the textarea
                                 (`onComposerKeydown`) and a
                                 direct click here both work.

                                 The `@mousedown.prevent` on
                                 each button is the
                                 unsung hero: it stops the
                                 textarea from losing focus
                                 (and triggering a
                                 `blur`-time state reset) the
                                 instant the user clicks a
                                 suggestion. Without it, the
                                 user clicks a row and the
                                 dropdown vanishes before the
                                 click handler runs. --}}
                            <div
                                x-show="suggestedUsers.length > 0"
                                x-cloak
                                x-on:click.outside="_closeMention()"
                                class="absolute left-2 right-2 top-full z-20 mt-1 max-h-60 overflow-y-auto rounded-md border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800"
                                data-test="comment-mention-dropdown"
                            >
                                <template x-for="(user, idx) in suggestedUsers" :key="user.id">
                                    <button
                                        type="button"
                                        x-on:mousedown.prevent="selectMention(user)"
                                        x-on:mouseenter="mentionActiveIndex = idx"
                                        :class="mentionActiveIndex === idx ? 'bg-zinc-100 dark:bg-zinc-700' : ''"
                                        class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm"
                                        data-test="comment-mention-option"
                                    >
                                        <template x-if="user.avatar_path">
                                            <img
                                                :src="avatarUrl(user)"
                                                :alt="user.name"
                                                class="h-6 w-6 shrink-0 rounded-full object-cover"
                                            />
                                        </template>
                                        <template x-if="! user.avatar_path">
                                            <span
                                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-500 text-[10px] font-semibold text-white"
                                                aria-hidden="true"
                                            ><span x-text="initials(user)"></span></span>
                                        </template>
                                        <span class="min-w-0 flex-1 truncate">
                                            <span class="font-medium" x-text="user.name"></span>
                                        </span>
                                        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" x-text="'@' + user.username"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        {{-- Composer footer: live word + char
                             counters on the left, Post button on
                             the right. The two counters share the
                             `tabular-nums` utility so the digit
                             columns stay aligned as the user
                             types (otherwise the "9 → 10"
                             transition would shift the layout
                             and the Post button would visibly
                             jump). The char counter is
                             colour-coded against maxChars:
                             zinc by default, amber at 90% of
                             the cap, rose at the cap. The 90%
                             threshold is a deliberate pre-warning
                             so the user has room to trim
                             before the textarea actually refuses
                             further input. --}}
                        <div class="flex items-center justify-between gap-3 border-t border-zinc-100 px-3 py-2 dark:border-zinc-700/60">
                            <div
                                id="comment-composer-meta"
                                class="flex items-center gap-3 text-xs tabular-nums text-zinc-500 dark:text-zinc-400"
                                data-test="comment-composer-meta"
                            >
                                <span data-test="comment-composer-word-count">
                                    <span class="font-medium" x-text="wordCount"></span>
                                    <span x-text="wordCount === 1 ? ' {{ __('word') }}' : ' {{ __('words') }}'"></span>
                                </span>
                                <span aria-hidden="true" class="text-zinc-300 dark:text-zinc-600">·</span>
                                <span
                                    data-test="comment-composer-char-count"
                                    :class="{
                                        'text-rose-600 dark:text-rose-400 font-semibold': charCount >= maxChars,
                                        'text-amber-600 dark:text-amber-400': charCount >= warningThreshold && charCount < maxChars,
                                        'text-zinc-500 dark:text-zinc-400': charCount < warningThreshold,
                                    }"
                                >
                                    <span x-text="charCount"></span> / <span x-text="maxChars"></span>
                                </span>
                            </div>
                            <button
                                type="submit"
                                class="inline-flex items-center gap-2 rounded-md bg-zinc-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 dark:focus-visible:ring-offset-zinc-800"
                                x-bind:disabled="body.trim() === ''"
                                data-test="comment-submit"
                                wire:loading.attr="disabled"
                                wire:target="postComment"
                            >
                                <span wire:loading.remove wire:target="postComment">{{ __('Post') }}</span>
                                <span wire:loading wire:target="postComment" class="inline-flex items-center gap-1">
                                    <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-dasharray="32" stroke-dashoffset="16" stroke-linecap="round"/>
                                    </svg>
                                    {{ __('Posting…') }}
                                </span>
                            </button>
                        </div>
                    </form>
                    {{-- Keyboard-shortcut hint. Sits
                         immediately below the form (still
                         inside the @auth block) so it's
                         only visible to signed-in users
                         who can actually use the composer.
                         Mirrors the SoundCloud / Twitter
                         convention wired up in
                         `onComposerKeydown`: Enter (no
                         shift) submits, Shift+Enter inserts
                         a newline, the mention dropdown
                         keeps its own priority (Enter on a
                         highlighted row picks that user).
                         Each key chip uses `kbd` for
                         accessibility — screen readers
                         announce the literal "Enter" /
                         "Shift" instead of trying to read
                         the styling. The chip styling
                         matches the visual language of
                         Flux's docs so the page reads
                         like a single design system. --}}
                    <p
                        class="mt-1.5 flex items-center gap-1.5 px-1 text-xs text-zinc-500 dark:text-zinc-400"
                        data-test="comment-composer-hint"
                    >
                        <svg
                            class="h-3.5 w-3.5 shrink-0"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.75"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        ><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M8 14h8"/></svg>
                        <span>
                            {{ __('Press') }}
                            <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Enter</kbd>
                            {{ __('to post') }}
                        </span>
                        <span aria-hidden="true" class="text-zinc-300 dark:text-zinc-600">·</span>
                        <span>
                            <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Shift</kbd>
                            +
                            <kbd class="rounded border border-zinc-300 bg-zinc-100 px-1 py-0.5 font-mono text-[10px] text-zinc-700 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200">Enter</kbd>
                            {{ __('for a new line') }}
                        </span>
                    </p>
                    @endif
                @endauth
            </section>
            </div>

            {{--
              RIGHT CELL — 4 of 12 columns.
              Contains ONLY the cover image.
              The cell is aligned to the top
              of the grid row via
              `sm:items-start` on the outer
              grid, so the cover sits at the
              same vertical position as the
              title / artist row in the left
              cell.

              The cover is `aspect-square
              w-full`, so it fills the 4-col
              column on desktop and the
              single column on mobile (the
              cover is full width on a
              phone). The placeholder uses
              the same treatment.

              Why is the cover in its own
              right column (not the left
              side of ROW 1)?

              The user asked: "the cover
              image should be on the right
              side, everything else
              including the wave should be
              on the left in a grid."

              The cover is a visual anchor
              for the page; the content
              (title, play, artist,
              description, tags, actions,
              waveform, composer) is the
              story. Putting the cover in
              a dedicated right column
              means it stays visible as a
              "side panel" while the user
              scrolls through the content
              on the left. The empty space
              below the cover (the right
              column extends to the full
              height of the left content
              cell) is filled by the hero's
              colorthief-tinted gradient,
              which gives the empty space
              a subtle "tinted glass"
              effect rather than leaving
              it as bare background.

              `min-w-0` prevents the cover
              image's intrinsic width from
              blowing out the grid cell.
            --}}
            <div class="min-w-0 sm:col-span-4" data-test="track-cover-cell">
                @if ($track->cover_image_path)
                    {{-- The cover opens in the LIGHTBOX (the full
                         picture, as big as the screen allows). The
                         button IS the image: a separate "expand"
                         control would be one more thing to aim
                         at, and the image is the obvious target.
                         The accessible name says what it does. --}}
                    <button
                        type="button"
                        x-lightbox="{ url: @js($track->coverLargeUrl()), alt: @js($track->title) }"
                        x-lightbox:group="covers"
                        class="mx-auto block w-full cursor-zoom-in rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 sm:mx-0"
                        aria-label="{{ __('See the cover of :title in full size', ['title' => $track->title]) }}"
                        title="{{ __('See the cover in full size') }}"
                        data-test="track-cover-lightbox"
                    >
                        <img
                            src="{{ $track->coverUrl() }}"
                            alt="{{ $track->title }}"
                            class="aspect-square w-full rounded-lg object-cover shadow-md"
                            data-test="track-cover"
                        />
                    </button>
                @else
                    {{--
                      No cover uploaded: the DEFAULT BRAND GRADIENT
                      (violet into rose -- the logo's palette, the
                      same one the front-page hero uses) instead of a
                      flat zinc block. The gradient is dark in BOTH
                      modes, so the icon stays white in both.
                      `coverTintStyle` (the Alpine getter of
                      `cardWaveform`) tints the hero behind it with
                      the same palette when `cover_colors` is empty.
                    --}}
                    <div
                        class="mx-auto flex aspect-square w-full items-center justify-center rounded-lg bg-gradient-to-br from-violet-900 via-violet-800 to-rose-900 text-white/70 shadow-md sm:mx-0"
                        data-test="track-cover-placeholder"
                    >
                        <flux:icon.musical-note class="h-1/2 w-1/2" />
                    </div>
                @endif
            </div>
        </div>
        </section>

        {{--
          COMMENTS LIST — sits BELOW the hero, not
          inside it. The hero is the "track view"
          (what you'd see on SoundCloud when you click
          "play on a track"); the comments list is
          the "discussion" that hangs off the bottom.
          Mixing them would make the hero too tall on
          long-discussed tracks and defeat the purpose
          of grouping cover + title + actions +
          waveform + composer into one visual block.

          The page-level SIDEBAR sits to the right
          of the entire main section (hero +
          composer + comments), not just next to
          the comments.
        --}}
        <section class="mt-8 space-y-4">
            <x-section-heading id="comments" class="scroll-mt-4" icon="chat-bubble-left-right">
                {{ __('Comments') }}
                <span class="text-zinc-300">&middot;</span>
                <span class="text-zinc-300">{{ $track->comments_count }}</span>
            </x-section-heading>
            <ul id="comments-list" class="space-y-3" data-test="comments-list">
                @forelse ($this->comments as $comment)
                    <li class="flex gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700" data-test="comment-row">
                        <a
                            href="/p/{{ $comment->persona->slug }}"
                            wire:navigate
                            class="shrink-0"
                            aria-label="{{ __('View :name\'s profile', ['name' => $comment->persona->name]) }}"
                            data-test="comment-avatar-link"
                        >
                            @if ($comment->persona->avatar_path)
                                <img
                                    src="{{ \App\Support\StorageUrl::public($comment->persona->avatar_path, $comment->persona->avatarVersion()) }}"
                                    alt="{{ $comment->persona->name }}"
                                    class="h-10 w-10 rounded-full object-cover"
                                    data-test="comment-avatar-image"
                                />
                            @else
                                <div
                                    class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-500 text-sm font-medium text-white"
                                    data-test="comment-avatar-initials"
                                >
                                    {{ $comment->persona->initials() }}
                                </div>
                            @endif
                        </a>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                                <a href="/p/{{ $comment->persona->slug }}" class="font-medium underline" wire:navigate>{{ $comment->persona->name }}</a>

                                @if ($comment->timestamp_ms !== null)
                                    {{-- Timestamp pill: click to seek whichever
                                         player is currently playing this track
                                         (both the global + inline players listen
                                         for the window `seek-track` event). The
                                         event detail carries the trackId so a
                                         stale event from a previous track page
                                         can't misdirect a seek. --}}
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('seek-track', { trackId: {{ (int) $track->id }}, positionMs: {{ (int) $comment->timestamp_ms }} })"
                                        class="inline-flex items-center gap-1 rounded-full bg-zinc-900 px-2 py-0.5 text-xs font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-500 focus-visible:ring-offset-2 dark:bg-white dark:text-zinc-900 dark:focus-visible:ring-offset-zinc-800"
                                        aria-label="{{ __('Jump to :time', ['time' => $formatMs((int) $comment->timestamp_ms)]) }}"
                                        data-test="comment-timestamp"
                                    >
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <path d="M8 5v14l11-7z"/>
                                        </svg>
                                        <span>{{ $formatMs((int) $comment->timestamp_ms) }}</span>
                                    </button>
                                @endif

                                <span class="text-zinc-500">· {{ $comment->created_at->diffForHumans() }}</span>
                            </p>
                            {{-- Comment body. `whitespace-pre-wrap`
                                 preserves the user's explicit
                                 newlines, but it does NOT break
                                 inside a "word" — so a long URL or
                                 a long hash pasted into a comment
                                 would overflow the row and push
                                 the layout sideways. `break-words`
                                 (= `overflow-wrap: break-word`)
                                 is the standard safety net: the
                                 browser keeps natural break points
                                 (spaces, hyphens) where they exist,
                                 and only breaks inside a long token
                                 when it would otherwise overflow.
                                 `min-w-0` on the wrapping div
                                 above is what makes this work —
                                 without it the flex item refuses
                                 to shrink below its content size
                                 and `break-words` has nothing to
                                 do. --}}
                            <p class="mt-1 break-words whitespace-pre-wrap text-sm text-zinc-800 dark:text-zinc-200" data-test="comment-body">{!! $comment->renderedBody() !!}</p>

                            {{-- Per-row action row: Reply button.
                                 The @auth gate mirrors the gate on
                                 the composer above the comments
                                 list; a guest would never be able
                                 to post anyway, but the explicit
                                 check keeps the button from
                                 rendering for unauthenticated
                                 visitors. The visual treatment
                                 (zinc-600, hover: zinc-100) is
                                 deliberately subtle — the
                                 destructive Delete button is the
                                 one that needs the rose treatment;
                                 Reply is a primary, neutral
                                 action. --}}
                            <div class="mt-1.5 flex items-center gap-3 text-xs">
                                @auth
                                    <button
                                        type="button"
                                        wire:click="startReply({{ $comment->id }})"
                                        class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                        data-test="comment-reply"
                                    >
                                        <flux:icon.arrow-uturn-left class="h-3 w-3" />
                                        {{ __('Reply') }}
                                    </button>
                                @endauth
                            </div>

                            {{-- Nested replies. Indented under the
                                 parent with a 2 px zinc-100 left
                                 border so the visual relationship
                                 is obvious without a heavy divider.
                                 Each reply reuses the same
                                 `data-test` selectors as top-level
                                 comments (avatar-link, avatar-image,
                                 avatar-initials, comment-body,
                                 comment-delete) so existing tests
                                 pass on both shapes. Replies are
                                 ordered oldest-first inside the
                                 thread (the model's `replies()`
                                 relation uses `oldest()`), so a
                                 conversation reads naturally. --}}
                            @if ($comment->replies->isNotEmpty())
                                <ul class="mt-3 ml-2 space-y-3 border-l-2 border-zinc-100 pl-4 dark:border-zinc-800" data-test="comment-replies">
                                    @foreach ($comment->replies as $reply)
                                        <li class="flex gap-3" data-test="comment-row">
                                            <a
                                                href="/p/{{ $reply->persona->slug }}"
                                                wire:navigate
                                                class="shrink-0"
                                                aria-label="{{ __('View :name\'s profile', ['name' => $reply->persona->name]) }}"
                                                data-test="comment-avatar-link"
                                            >
                                                @if ($reply->persona->avatar_path)
                                                    <img
                                                        src="{{ \App\Support\StorageUrl::public($reply->persona->avatar_path, $reply->persona->avatarVersion()) }}"
                                                        alt="{{ $reply->persona->name }}"
                                                        class="h-8 w-8 rounded-full object-cover"
                                                        data-test="comment-avatar-image"
                                                    />
                                                @else
                                                    <div
                                                        class="flex h-8 w-8 items-center justify-center rounded-full bg-rose-500 text-xs font-medium text-white"
                                                        data-test="comment-avatar-initials"
                                                    >
                                                        {{ $reply->persona->initials() }}
                                                    </div>
                                                @endif
                                            </a>
                                            <div class="min-w-0 flex-1">
                                                <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                                                    <a href="/p/{{ $reply->persona->slug }}" class="font-medium underline" wire:navigate>{{ $reply->persona->name }}</a>
                                                    <span class="text-zinc-500">· {{ $reply->created_at->diffForHumans() }}</span>
                                                </p>
                                                <p class="mt-1 break-words whitespace-pre-wrap text-sm text-zinc-800 dark:text-zinc-200" data-test="comment-body">{!! $reply->renderedBody() !!}</p>
                                                <div class="mt-1.5 flex items-center gap-3 text-xs">
                                                    @auth
                                                        <button
                                                            type="button"
                                                            wire:click="startReply({{ $reply->id }})"
                                                            class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                                            data-test="comment-reply"
                                                        >
                                                            <flux:icon.arrow-uturn-left class="h-3 w-3" />
                                                            {{ __('Reply') }}
                                                        </button>
                                                    @endauth
                                                    @can('delete', $reply)
                                                        <button
                                                            type="button"
                                                            wire:click="deleteComment({{ $reply->id }})"
                                                            wire:confirm="{{ __('Delete this comment?') }}"
                                                            class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-300"
                                                            aria-label="{{ __('Delete comment') }}"
                                                            data-test="comment-delete"
                                                        >
                                                            <flux:icon.trash class="h-3 w-3" />
                                                            {{ __('Delete') }}
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        @can('delete', $comment)
                            {{-- Comment-level delete.

                                 Renders only for the comment author
                                 OR the track owner. The visual
                                 treatment matches the rest of the
                                 "danger" affordances in the app
                                 (the track delete button on the
                                 header, the banner delete button
                                 inside the audio-missing alert):
                                 rose text + a subtle rose-tinted
                                 hover background so the button
                                 reads as a destructive action at
                                 a glance, not a neutral secondary.

                                 `rounded px-1.5 py-0.5` gives the
                                 hover background enough area to
                                 feel intentional without making
                                 the chip itself feel heavy — a
                                 full-width border (like the track
                                 delete button uses) would
                                 dominate the small comment row.

                                 The button is intentionally NOT
                                 type="submit" — it's a
                                 Livewire action, and the wire:confirm
                                 modal is what protects against
                                 accidental clicks. --}}
                            <button
                                type="button"
                                wire:click="deleteComment({{ $comment->id }})"
                                wire:confirm="{{ __('Delete this comment?') }}"
                                class="inline-flex self-start items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-300"
                                aria-label="{{ __('Delete comment') }}"
                                data-test="comment-delete"
                            >
                                <flux:icon.trash class="h-3 w-3" />
                                {{ __('Delete') }}
                            </button>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-zinc-500">{{ __('No comments yet.') }}</li>
                @endforelse
            </ul>
        </section>

        {{-- REPLACE AUDIO modal. The track keeps everything
             else (title, artwork, tags, comments, likes) --
             only the recording is swapped. The waveform is
             rebuilt in the background, so the track is
             "processing" for a few seconds. Owner + the
             `reupload-tracks` permission only. --}}
        @if ($isOwner && $canReplaceAudio)
            <flux:modal wire:model="showAudioModal" focusable class="max-w-lg" data-test="replace-audio-modal">
                <form
                    wire:submit.prevent="replaceAudio"
                    class="space-y-4"
                    data-test="replace-audio-form"
                >
                    <div>
                        <flux:heading size="lg">{{ __('Replace the audio') }}</flux:heading>
                        <flux:subheading>{{ __('Upload the recording again. The tags and the comments stay as they are.') }}</flux:subheading>
                    </div>

                    <label class="flex cursor-pointer items-start gap-3">
                        <flux:checkbox wire:model="useFileMetadata" :checked="$useFileMetadata" class="mt-0.5" data-test="replace-audio-use-metadata" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Use the file’s metadata') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('The new file usually knows more than the form does: its title, its artist, its genre and the album art it carries. Tick this to fill the track’s title, its main artists, its genre and its cover image from the file. The description is only filled when the track has none.') }}
                            </span>
                        </span>
                    </label>

                    <flux:field>
                        <flux:label>{{ __('Audio file') }}</flux:label>
                        <input
                            type="file"
                            wire:model="audioFile"
                            accept="audio/mpeg,audio/mp4,audio/ogg,audio/wav,audio/x-wav,audio/webm,audio/flac"
                            data-test="replace-audio-input"
                            class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                        />
                        <flux:description>
                            {{ __('MP3, M4A, OGG, WAV, WEBM or FLAC. Max size: :size.', ['size' => \App\Support\HumanFileSize::forHumans((int) config('media.audio.max_bytes'))]) }}
                        </flux:description>
                        <flux:error name="audioFile" />
                    </flux:field>

                    <div class="flex justify-end gap-2">
                        <flux:button icon="x-mark" variant="filled" type="button" wire:click="closeAudioModal" data-test="replace-audio-cancel">
                            {{ __('Cancel') }}
                        </flux:button>
                        <flux:button icon="arrow-up-tray" variant="primary" type="submit" data-test="replace-audio-submit" wire:loading.attr="disabled" wire:target="replaceAudio">
                            <span wire:loading.remove wire:target="replaceAudio">{{ __('Upload') }}</span>
                            <span wire:loading wire:target="replaceAudio">{{ __('Uploading…') }}</span>
                        </flux:button>
                    </div>
                </form>
            </flux:modal>
        @endif

        {{-- EDIT modal --}}
        @if ($isOwner)
            <flux:modal wire:model="showEditModal" focusable class="max-w-2xl" data-test="edit-track-modal">
                <form
                    wire:submit.prevent="saveEdit"
                    class="space-y-4"
                    {{-- The form's Alpine scope lives in a BUNDLED
                         module (resources/js/track-cover-upload.js,
                         registered as `trackEditForm`) -- the CSP-safe
                         Alpine build cannot parse an inline object with
                         methods, and the scope carries the cover-upload
                         state and the cover-color state (see below). --}}
                    x-data="trackEditForm({ colorsJson: @js(json_encode($this->coverColors)) })"
                    data-test="edit-track-form"
                >
                    <div>
                        <flux:heading size="lg">{{ __('Edit track') }}</flux:heading>
                        <flux:subheading>{{ __('Update the title, description, tags, and cover image. The recording itself is replaced from the track page.') }}</flux:subheading>
                    </div>

                    {{-- Tab strip. Three tabs: Details (the
                         every-day fields), Lyrics (the plain-text
                         lyrics) and Advanced (the per-track
                         permission flags: downloads). State is
                         Alpine-local (no Livewire roundtrip per
                         click) because the tabs are pure view
                         switching. Flux doesn't ship a free
                         tabs component (it's a Pro feature),
                         so the tabs are plain buttons styled
                         to match the rest of the modal. --}}
                    <div class="flex border-b border-zinc-200 dark:border-zinc-700" role="tablist" data-test="edit-tabs">
                        <button
                            type="button"
                            role="tab"
                            x-on:click="tab = 'details'"
                            x-bind:aria-selected="tab === 'details' ? 'true' : 'false'"
                            data-test="edit-tab-details"
                            class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2 text-sm font-medium transition"
                            x-bind:class="tab === 'details'
                                ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                                : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            <flux:icon.information-circle class="h-4 w-4" />
                            {{ __('Details') }}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            x-on:click="tab = 'lyrics'"
                            x-bind:aria-selected="tab === 'lyrics' ? 'true' : 'false'"
                            data-test="edit-tab-lyrics"
                            class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2 text-sm font-medium transition"
                            x-bind:class="tab === 'lyrics'
                                ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                                : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            <flux:icon.document-text class="h-4 w-4" />
                            {{ __('Lyrics') }}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            x-on:click="tab = 'advanced'"
                            x-bind:aria-selected="tab === 'advanced' ? 'true' : 'false'"
                            data-test="edit-tab-advanced"
                            class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2 text-sm font-medium transition"
                            x-bind:class="tab === 'advanced'
                                ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                                : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            <flux:icon.adjustments-horizontal class="h-4 w-4" />
                            {{ __('Advanced') }}
                        </button>
                    </div>

                    <div
                        role="tabpanel"
                        x-show="tab === 'details'"
                        x-cloak
                        class="space-y-4"
                        data-test="edit-tab-panel-details"
                    >
                        <flux:field>
                            <flux:label>{{ __('Title') }}</flux:label>
                            <flux:input wire:model="editTitle" required maxlength="255" data-test="edit-title" />
                            <flux:error name="editTitle" />
                        </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Description') }}</flux:label>
                        <flux:textarea wire:model="editDescription" rows="3" maxlength="5000" data-test="edit-description" />
                        <flux:error name="editDescription" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Main Artist(s)') }}</flux:label>
                        <flux:input wire:model="editArtists" maxlength="255" placeholder="{{ __('Your artist name') }}" data-test="edit-artists" />
                        <flux:description>{{ __('Tip: Use commas to add multiple artist names. Leave it empty to use your profile name.') }}</flux:description>
                        <flux:error name="editArtists" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Genre') }}</flux:label>
                        <flux:select wire:model="editGenreId" data-test="edit-genre">
                            <option value="0">{{ __('No genre') }}</option>
                            @foreach ($genres as $genre)
                                <option value="{{ $genre->id }}">{{ $genre->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:error name="editGenreId" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Tags') }}</flux:label>
                        <flux:input wire:model="editTags" maxlength="255" placeholder="{{ __('Comma-separated, e.g. ambient, lofi, instrumental') }}" data-test="edit-tags" />
                        <flux:description>{{ __('Optional. Up to 255 characters.') }}</flux:description>
                        <flux:error name="editTags" />
                    </flux:field>

                    <flux:field variant="inline">
                        <flux:checkbox wire:model="editIsPublic" :checked="$editIsPublic" data-test="edit-is-public" />
                        <flux:label>{{ __('Public') }}</flux:label>
                        <flux:description>{{ __('Anyone with the link can view public tracks.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Cover image') }}</flux:label>

                        {{-- THE CURRENT COVER -- the "image location" the
                             user watches. Three things are bound here to
                             the form's `trackEditForm` scope:
                               * the LIVE PREVIEW of the freshly cropped
                                 cover (the cropper broadcasts the blob URL
                                 on `cropper:editCover:preview-ready`; the
                                 img swaps its src the moment the user
                                 confirms the crop -- before they commit
                                 with "Save changes");
                               * the UPLOAD PROGRESS bar (the cropper
                                 broadcasts 0..100 on
                                 `cropper:editCover:upload-progress`), so
                                 the user SEES the upload working AT the
                                 image, not just on a button; and
                               * the saved cover is the fallback src (the
                                 THUMB -- a 512px derivative, plenty for
                                 this 64px preview). --}}
                        @if ($track->cover_image_path)
                            <div class="relative mb-2 flex items-center gap-3" data-test="edit-current-cover">
                                <div class="relative h-16 w-16 shrink-0 overflow-hidden rounded">
                                    <img
                                        :src="coverPreviewUrl || @js($track->coverThumbUrl())"
                                        alt="{{ $track->title }}"
                                        class="h-16 w-16 rounded object-cover"
                                    />
                                    {{-- The progress overlay -- sits on the
                                         image while the cropped Blob is in
                                         flight. --}}
                                    <div
                                        x-show="coverUploading"
                                        x-cloak
                                        class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-zinc-900/70"
                                        data-test="edit-cover-progress"
                                    >
                                        <svg class="h-5 w-5 animate-spin text-white" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                        </svg>
                                        <span class="text-[10px] font-medium tabular-nums text-white" x-text="coverProgress + '%'">0%</span>
                                    </div>
                                </div>
                                <div class="min-w-0">
                                    <label class="inline-flex items-center gap-2 text-sm" :class="coverUploading ? 'opacity-50' : ''">
                                        <input
                                            type="checkbox"
                                            wire:model="editRemoveCover"
                                            class="rounded"
                                            data-test="edit-remove-cover"
                                            x-bind:disabled="coverUploading"
                                        />
                                        <span>{{ __('Remove current cover') }}</span>
                                    </label>
                                    <p
                                        x-show="coverUploading"
                                        x-cloak
                                        class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                                    >
                                        {{ __('Uploading the new cover…') }} <span class="tabular-nums" x-text="coverProgress + '%'">0%</span>
                                    </p>
                                </div>
                            </div>
                        @endif

                        {{-- The CROPPER (the shared component used by
                             the profile edit modal's avatar + banner).
                             Square crop, 1024px output; the cropped Blob
                             is uploaded to `editCover` via `$wire.upload`
                             -- NOT wire:model -- so only the crop lands
                             on the server, never the multi-megabyte
                             original. The cropper's progress events feed
                             the overlay above and gate the modal's save
                             button below. --}}
                        <x-image-cropper
                            property="editCover"
                            :viewportWidth="250"
                            :viewportHeight="250"
                            :boundaryWidth="320"
                            :boundaryHeight="320"
                            :outputSize="1024"
                            :outputQuality="0.92"
                            :label="__('Cover image')"
                            dataTest="edit-cover"
                        />
                        <flux:description>
                            {{ __('Optional. Square crop. Replaces the current cover. Max size: :size.', ['size' => \App\Support\HumanFileSize::forHumans((int) config('media.cover.max_bytes'))]) }}
                        </flux:description>
                        <flux:error name="editCover" />
                    </flux:field>
                    </div>

                    <div
                        role="tabpanel"
                        x-show="tab === 'lyrics'"
                        x-cloak
                        class="space-y-4"
                        data-test="edit-tab-panel-lyrics"
                    >
                        <flux:field>
                            <flux:label>{{ __('Lyrics') }}</flux:label>
                            <flux:textarea
                                wire:model="editLyrics"
                                rows="12"
                                maxlength="20000"
                                placeholder="{{ __('Paste the lyrics here. Line breaks are preserved.') }}"
                                class="font-mono text-sm"
                                data-test="edit-lyrics"
                            />
                            <flux:description>
                                {{ __('Optional. Plain text, up to 20 000 characters. Shown to everyone in the lyrics modal.') }}
                            </flux:description>
                            <flux:error name="editLyrics" />
                        </flux:field>
                    </div>

                    <div
                        role="tabpanel"
                        x-show="tab === 'advanced'"
                        x-cloak
                        class="space-y-4"
                        data-test="edit-tab-panel-advanced"
                    >
                        {{-- The four colors the card is painted
                             with (the pickers are further down
                             this tab). --}}
                        @php($colors = $this->coverColors)
                        <flux:field>
                            <flux:label>{{ __('URL slug') }}</flux:label>
                            <flux:input
                                wire:model.live.debounce.300ms="editSlug"
                                maxlength="255"
                                required
                                data-test="edit-slug"
                            />
                            <flux:description>
                                {{ __('The public URL of this track is :url. The slug must be unique (no other track can have the same slug). Use lowercase letters, numbers, and hyphens.', [
                                    'url' => route('tracks.show', ['persona' => $track->persona->slug, 'track' => '<slug>'], absolute: false),
                                ]) }}
                            </flux:description>
                            <flux:error name="editSlug" />
                        </flux:field>

                        <flux:field variant="inline">
                            <flux:checkbox wire:model="editIsDownloadable" :checked="$editIsDownloadable" data-test="edit-is-downloadable" />
                            <flux:label>{{ __('Allow downloads') }}</flux:label>
                            <flux:description>
                                {{ __('When enabled, the track card’s "More" menu shows a "Download" entry that saves the audio file to disk. Streaming is always available for public tracks regardless of this flag.') }}
                            </flux:description>
                        </flux:field>

                        <flux:field variant="inline">
                            <flux:checkbox wire:model="editIsExplicit" :checked="$editIsExplicit" data-test="edit-is-explicit" />
                            <flux:label>{{ __('Contains explicit content') }}</flux:label>
                            <flux:description>{{ __('The badge is displayed next to the track title.') }}</flux:description>
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('License') }}</flux:label>
                            <flux:select wire:model="editLicense" data-test="edit-license">
                                @foreach (\App\Enums\TrackLicense::options() as $license)
                                    <option value="{{ $license->value }}">{{ $license->label() }}</option>
                                @endforeach
                            </flux:select>
                            <flux:description>{{ __('Creative Commons licences let other people reuse your track under certain conditions.') }}</flux:description>
                            <flux:error name="editLicense" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Buy link') }}</flux:label>
                            <flux:input wire:model="editPurchaseUrl" type="url" maxlength="2048" placeholder="{{ __('https://') }}" data-test="edit-purchase-url" />
                            <flux:error name="editPurchaseUrl" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Record label') }}</flux:label>
                            <flux:input wire:model="editLabelName" maxlength="255" data-test="edit-label-name" />
                            <flux:error name="editLabelName" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Release title') }}</flux:label>
                            <flux:input wire:model="editReleaseTitle" maxlength="255" data-test="edit-release-title" />
                            <flux:error name="editReleaseTitle" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Release date') }}</flux:label>
                            <flux:input wire:model="editReleaseDate" type="date" data-test="edit-release-date" />
                            <flux:error name="editReleaseDate" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Publisher') }}</flux:label>
                            <flux:input wire:model="editPublisher" maxlength="255" data-test="edit-publisher" />
                            <flux:error name="editPublisher" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('Composer') }}</flux:label>
                            <flux:input wire:model="editComposer" maxlength="255" data-test="edit-composer" />
                            <flux:error name="editComposer" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('ISRC') }}</flux:label>
                            <flux:input wire:model="editIsrc" maxlength="20" placeholder="ABCDE12345" data-test="edit-isrc" />
                            <flux:error name="editIsrc" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('P line') }}</flux:label>
                            <flux:input wire:model="editPLine" maxlength="255" data-test="edit-p-line" />
                            <flux:error name="editPLine" />
                        </flux:field>

                        {{-- The CARD COLORS -- the four colors the
                             card's gradient (and the waveform's
                             tint) are built from. They are
                             EXTRACTED from the cover image when
                             the cover is uploaded, and the artist
                             can change every one of them here.

                             The keys are the column's own:
                             `color_one_*` is the PRIMARY color
                             (the card fades it into itself), and
                             `color_two_*` is the SECONDARY one
                             (the track page's hero and the
                             sidebar fade the primary into it).
                             The `_light` / `_dark` suffix names
                             the PAGE the color is used on: the
                             `*_light` pair is the one the DARK
                             page uses, the `*_dark` pair the one
                             the LIGHT page uses.

                             The pickers are HTML5 color inputs
                             (the browser's own palette); the
                             preview bar below them shows the
                             card's gradient as it is picked. --}}
                        <flux:field>
                            <flux:label>{{ __('Card colors') }}</flux:label>
                            <flux:description>
                                {{ __('These four colors are taken from the cover image and used for the card’s gradient and the waveform’s tint. Change any of them here.') }}
                            </flux:description>

                            <div class="space-y-3" data-test="edit-cover-colors">
                                @foreach ([
                                    'color_one_light' => __('Primary color (dark theme)'),
                                    'color_one_dark' => __('Primary color (light theme)'),
                                    'color_two_light' => __('Secondary color (dark theme)'),
                                    'color_two_dark' => __('Secondary color (light theme)'),
                                ] as $colorKey => $colorLabel)
                                    <div class="flex items-center gap-3">
                                        <input
                                            id="edit-color-{{ $colorKey }}"
                                            type="color"
                                            wire:model.live.debounce.500ms="editCoverColors.{{ $colorKey }}"
                                            x-on:input="setCoverColor('{{ $colorKey }}', $event.target.value)"
                                            value="{{ $colors[$colorKey] }}"
                                            class="h-9 w-9 shrink-0 cursor-pointer rounded border border-zinc-300 bg-transparent p-0.5 dark:border-zinc-600"
                                            data-test="edit-color-{{ $colorKey }}"
                                        />
                                        <label
                                            for="edit-color-{{ $colorKey }}"
                                            class="min-w-0 flex-1 text-sm text-zinc-700 dark:text-zinc-300"
                                        >
                                            {{ $colorLabel }}
                                        </label>
                                        <span
                                            class="font-mono text-xs tabular-nums text-zinc-500 dark:text-zinc-400"
                                            x-text="coverColor('{{ $colorKey }}')"
                                            data-test="edit-color-value-{{ $colorKey }}"
                                        ></span>
                                    </div>
                                @endforeach

                                {{-- The preview: the card's gradient,
                                     exactly as the card renders it
                                     (the primary fading into a
                                     lighter variation of itself). --}}
                                <div
                                    class="h-12 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                                    x-bind:style="coverColorPreviewStyle"
                                    data-test="edit-cover-colors-preview"
                                ></div>
                            </div>
                            <flux:error name="editCoverColors" />
                        </flux:field>
                    </div>

                    <div class="flex justify-end gap-2">
                        <flux:button icon="x-mark" variant="filled" type="button" wire:click="closeEditModal" data-test="edit-cancel"
                            x-bind:disabled="coverUploading">
                            {{ __('Cancel') }}
                        </flux:button>
                        {{-- The save button is DISABLED (with the upload
                             percent as its label) while the cropped cover
                             is still in flight -- the user asked: "disable
                             the save button or show progress on the save
                             button until it is uploaded". Saving mid-upload
                             would commit a temp file that no longer exists
                             (the upload finishes into the SAME property).
                             `wire:loading.attr="disabled"` still guards the
                             save request itself. --}}
                        <flux:button icon="check" variant="primary" type="submit" data-test="edit-save" wire:loading.attr="disabled" wire:target="saveEdit"
                            x-bind:disabled="coverUploading">
                            <span wire:loading.remove wire:target="saveEdit" x-show="! coverUploading">{{ __('Save changes') }}</span>
                            <span wire:loading.remove wire:target="saveEdit" x-show="coverUploading" x-cloak class="tabular-nums" x-text="'Uploading cover… ' + coverProgress + '%'">Uploading cover…</span>
                            <span wire:loading wire:target="saveEdit">{{ __('Saving…') }}</span>
                        </flux:button>
                    </div>
                </form>
            </flux:modal>
        @endif
    </article>
        </div>

        {{-- PAGE SIDEBAR (right column on
             `lg:`, full-width below the
             main section on smaller
             viewports). Sticky so the
             stats stay in view while the
             user scrolls through the
             long article (hero + comment
             composer + comments list). --}}
        <div class="lg:col-span-4" data-test="track-page-sidebar-cell">
            <x-track-sidebar
                :track="$track"
                :owner="$track->persona"
                :stats="[
                    'plays' => $track->plays_count,
                    'likes' => $track->likes_count,
                    'reposts' => $track->reposts_count,
                    'comments' => $track->comments_count,
                ]"
                :cover-colors="$track->cover_colors"
                :articles="$referencingArticles"
                :related-tracks="$relatedTracks"
            />
        </div>
    </div>
</div>