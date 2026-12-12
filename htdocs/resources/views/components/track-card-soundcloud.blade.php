@props([
    'track',
    'showUploader' => true,
])

{{-- SoundCloud-style "sound" card.
     Used on the user profile sub-pages (All / Popular tracks /
     Tracks / Reposts) -- the small list-row track-card
     (`<x-track-card>`) is too compact for a profile page
     where the user is browsing a single creator's content and
     wants the same visual density they get on the global
     stream / track page.

     The structure mirrors the SoundCloud HTML contract:

       .sound__body
         .sound__artwork           -- square cover on the left
         .sound__content           -- right column
           .sound__header
             .soundTitle
               .soundTitle__playButton      -- round play button
               .soundTitle__usernameTitleContainer
                 .soundTitle__secondary      -- uploader link
                 .soundTitle__title          -- track title link
               .soundTitle__additionalContainer
                 .soundTitle__uploadTime     -- "5 hours ago"
                 .soundTitle__tagContainer   -- tag chips
               -- "Add to queue" button (top right)
           .sound__footer
             .sound__soundActions     -- like, repost, share, copy, more
             .sound__footerRight
               .sound__soundStats     -- plays count

     Some SoundCloud features (inline waveform, inline comment
     composer) are NOT rendered here -- they're heavy (one
     WaveSurfer per card) and the profile page is a
     browse-context, not a play context. Clicking the cover or
     the play button routes to the track page (or fires the
     same `track-selected` window event the small track-card
     uses) so the user still gets the full experience in one
     click.

     The class names mirror the SoundCloud conventions so a
     designer can copy-paste styles from a SoundCloud
     component library without renaming every node. The
     Tailwind utility classes below them give the page a
     consistent look with the rest of the app. --}}

@php
    // Owner privacy: don't leak the track's owner name if
    // the card is being rendered with `showUploader=false`
    // (we still need the name for the player event, so
    // capture it into a local first).
    $artist = $track->persona->name ?? '';
@endphp

<div
    wire:key="track-card-sc-{{ $track->id }}"
    {{-- COVER TINT — the same mode-aware gradient the
         track page's hero carries (`coverTint`,
         resources/js/cover-tint.js): the server-extracted
         cover colors (`Track::extractAndSaveCoverColors()`
         stores a light + dark derivative of each of the two
         dominant pixel clusters on the track), the LIGHT
         pair on the dark page and the DARK pair on the
         light one, flipped live when the appearance
         toggles. A track without cover colors gets the
         DEFAULT brand gradient (violet into rose) -- the
         same pairing the page hero falls back to, so a
         cover-less card is tinted like every other, just
         with the brand palette. The colors travel as a
         JSON STRING: the CSP-safe Alpine build has no
         `JSON` global, so the factory decodes the string.
         The gradient is SEMI-TRANSPARENT (25-50% alphas),
         so the zinc hover wash still reads through it. --}}
    {{-- sound__body: the CARD's tint scope. `primaryOnly: true`
         gives the card a PRIMARY-ONLY gradient (the cover's first
         color fading into a slight variation of itself, 50% ->
         25% alpha -- the user's example: `linear-gradient(180deg,
         #a78bfa7f 0%, #a78bfa3f 100%)` for the default) while the
         track page hero and the sidebar keep the primary ->
         secondary pair. The colors travel as a JSON STRING -- the
         CSP-safe Alpine build has no `JSON` global. --}}
    x-data="coverTint({ colorsJson: @js(json_encode($track->hasCoverColors() ? $track->cover_colors : [])), primaryOnly: true })"
    :style="coverTintStyle"
    :data-has-cover-tint="hasCoverTint ? 'true' : 'false'"
    class="sound__body sound flex flex-col gap-3 rounded-lg border border-zinc-200 p-3 transition hover:border-zinc-300 hover:bg-zinc-50 sm:flex-row sm:gap-4 sm:p-4 dark:border-zinc-700 dark:hover:border-zinc-600 dark:hover:bg-zinc-800/50"
    data-test="track-card-soundcloud"
    data-track-id="{{ $track->id }}"
>
    {{-- sound__artwork: the cover column. On sm+ it is a
         FIXED-WIDTH column (154 px -- the height the content
         column gives the card) and the cover FILLS it as a
         SQUARE (`sm:w-full sm:aspect-square`): the artwork is
         therefore as large as the card's height, it is square
         on every card, and the waveform and the actions stay to
         its right in the content column.
         The width has to be definite: a cover whose width is
         derived from its HEIGHT (`aspect-ratio` + `h-full`)
         would be measured before the card knows how tall it
         is, so the column would collapse and the artwork
         would overlap the text.
         BELOW `sm` THE COLUMN IS HIDDEN -- there the cover
         stands to the LEFT of the play button, inside the
         header row (see the second copy in `soundTitle`), at
         its old 80 px size. The whole block is a link to the
         track page so clicking the cover (anywhere except the
         play button) navigates there; wire:navigate is used so
         navigation feels like a SPA transition rather than a
         full page reload. The cover markup itself is the
         shared `x-track-card-cover`. --}}
    <div
        class="sound__artwork relative hidden shrink-0 sm:block sm:w-44"
        data-test="track-card-soundcloud-artwork"
    >
        <x-track-card-cover :track="$track" :large="true" />
    </div>

    {{-- sound__content: the right column. min-w-0
         is load-bearing -- a long title or uploader
         name without it would refuse to shrink and
         would push the footer wider than the parent
         flex container.

         x-data is on this div (not on the waveform)
         so the play button (in sound__header) and the
         waveform (below) share the same Alpine scope.
         That way the play button can call
         `onPlayClick()` (which checks
         `isCurrentTrack` from the shared
         playerPosition store to decide whether to
         play this track or pause the global player)
         and the waveform's `@click` can call
         `onWaveformClick()` (which dispatches
         `seek-track` for the global player) -- both
         methods live on the same Alpine factory. --}}
    <div
        class="sound__content sound min-w-0 flex-1"
        x-data="cardWaveform({
            trackId: @js($track->id),
            peaksUrl: @js($track->peaksUrl()),
            duration: {{ (int) ($track->duration_ms ?? 0) / 1000 }},
            playCount: {{ (int) $track->plays_count }},
            {{-- The COVER COLORS for the waveform BARS -- the
                 same payload the track page's hero passes:
                 `_applyExtractedColors()` paints the bars with
                 the mode-matching derivative (the LIGHT pair
                 on the dark page, the DARK pair on the light
                 one; a cover-less track keeps the zinc/rose
                 default, exactly like the page hero). The
                 colors travel as a JSON STRING -- the CSP-safe
                 Alpine build has no `JSON` global. --}}
            coverColorsJson: @js(json_encode($track->hasCoverColors() ? $track->cover_colors : [])),
            {{-- TWO COLOURS: the PLAYED part of the waveform wears
                 the site's rose accent (the same colour the default,
                 cover-less waveform uses for its progress), so the
                 listener can SEE the progress as the track plays.
                 The track page's hero keeps one uniform colour --
                 there the playhead cursor says where the track
                 stands. --}}
            twoTone: true,
        })"
    >

        {{-- sound__header: play button, uploader,
             title, upload time, tags. The play button
             is a sibling of the title (not nested
             inside the link) so clicking it doesn't
             follow the link. The dispatch is the
             same window CustomEvent the small
             track-card uses, so the global player
             picks it up identically. --}}
        <div
            class="sound__header mb-2"
            data-test="track-card-soundcloud-header"
        >
            <div class="soundTitle flex min-w-0 items-start gap-3">
                {{-- The cover, LEFT of the play button, on the
                     narrow screens only (below `sm`, where the
                     card is stacked). It is the second copy of
                     `x-track-card-cover` -- see the hidden
                     `sound__artwork` column above for why. The
                     wrapper is `aria-hidden` (the screen reader
                     already has the canonical link) and the link
                     inside is not focusable. --}}
                <div class="sm:hidden" aria-hidden="true" data-test="track-card-soundcloud-artwork-mobile">
                    <x-track-card-cover :track="$track" :focusable="false" />
                </div>

                {{-- play button (round, rose-500 background
                     so it reads as the primary CTA on the
                     card). Sits on the left of the title
                     block on desktop, above on mobile --
                     a flex-col/flex-row swap on sm+.

                     Click dispatches the same
                     `track-selected` window event the
                     small track-card uses; the global
                     player picks it up and starts the
                     track in its own audio element. We
                     do NOT call any Livewire method from
                     this button -- doing so would trigger
                     a server roundtrip and re-render the
                     card, which would destroy the
                     WaveSurfer instance in the
                     waveform below and briefly leave the
                     card with no preview.

                     The previous version had
                     `wire:click="toggleLike(
                     {{ $track->id }})"` on this button
                     by accident (a copy-paste from the
                     Like button), which toggled the like
                     state on play. The current version
                     delegates to `onPlayClick()` on the
                     Alpine factory, which checks
                     `isCurrentTrack` from the shared
                     playerPosition store. When this
                     card's track IS the global
                     player's current track,
                     `onPlayClick()` dispatches
                     `player-toggle-play` (the global
                     player pauses / resumes). When it
                     is NOT, `onPlayClick()` dispatches
                     `track-selected` with the full
                     track payload.

                     The icon swaps between play and
                     pause based on the factory's
                     `showPauseIcon` getter (true when
                     this card's track is the global
                     player's current track AND the
                     global player is actively
                     playing). --}}
                {{-- 30% bigger below `lg` -- the touch target
                     grows where phones and tablets tap it
                     (see the header's mobile icons). --}}
                <button
                    type="button"
                    x-on:click="onPlayClick({
                        id: @js($track->id),
                        slug: @js($track->slug),
                        title: @js($track->title),
                        artist: @js($track->persona->name),
                        duration_ms: @js($track->duration_ms),
                        cover_url: @js($track->coverThumbUrl()),
                        {{-- The opaque stream address: the player builds
                             the audio URL from it and starts playing
                             without a server round trip. A Blade comment,
                             NOT a JS one -- the CSP-safe Alpine build
                             cannot parse a comment inside an attribute. --}}
                        stream_key: @js($track->stream_key),
audio_file_url: @js($track->audioFileUrl()),
                        is_public: @js($track->is_public),
                    })"
                    class="soundTitle__playButton flex h-[3.25rem] w-[3.25rem] lg:h-10 lg:w-10 shrink-0 items-center justify-center rounded-full bg-rose-500 text-white shadow-md transition hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-zinc-800"
                    :aria-label="isLoading ? @js(__('Loading :title', ['title' => $track->title])) : (showPauseIcon ? @js(__('Pause :title', ['title' => $track->title])) : @js(__('Play :title', ['title' => $track->title])))"
                    :aria-pressed="showPauseIcon ? 'true' : 'false'"
                    aria-label="{{ __('Play :title', ['title' => $track->title]) }}"
                    :title="isLoading ? @js(__('Loading')) : (showPauseIcon ? @js(__('Pause')) : @js(__('Play')))"
                    data-test="track-card-soundcloud-play"
                >
                    {{-- The button shows ONE icon at a time:
                         the play triangle when the card's
                         track is not the global player's
                         current track (or the global player
                         is paused), the pause bars when it
                         IS the current track AND the global
                         player is actively playing. We use
                         `<template x-if>` (NOT `x-show` on
                         two SVGs) so only one icon is in
                         the DOM at a time. With `x-show`,
                         the source has both SVGs and the
                         inactive one is just `display: none`
                         -- readers looking at the markup see
                         "play AND pause" icons on the same
                         button, which is misleading, and on
                         first paint (before Alpine hydrates)
                         both icons would briefly be
                         visible. `x-if` adds / removes the
                         element from the DOM based on the
                         condition, so the source is honest
                         and there's no first-paint flash. --}}
                    <template x-if="isLoading">
                        <svg
                            class="h-[1.3rem] w-[1.3rem] lg:h-4 lg:w-4 animate-spin"
                            viewBox="0 0 24 24"
                            fill="none"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                        </svg>
                    </template>
                    <template x-if="! isLoading && ! showPauseIcon">
                        <svg
                            class="ml-0.5 h-[1.3rem] w-[1.3rem] lg:h-4 lg:w-4"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path d="M8 5v14l11-7z"/>
                        </svg>
                    </template>
                    <template x-if="! isLoading && showPauseIcon">
                        <svg
                            class="h-[1.3rem] w-[1.3rem] lg:h-4 lg:w-4"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path d="M6 4h4v16H6V4zm8 0h4v16h-4V4z"/>
                        </svg>
                    </template>
                </button>

                {{-- uploader + title block. min-w-0 lets
                     the long title truncate. The whole
                     block links to the track page; the
                     uploader's name links to the uploader's
                     profile (the inner anchor wins). --}}
                <div class="soundTitle__usernameTitleContainer min-w-0 flex-1">
                    @if ($showUploader)
                        {{-- The uploader's (artist's) name: 40%
                             BIGGER than it was -- `text-xs` (0.75rem)
                             -> `text-[1.05rem]` (1.05rem, the
                             exact +40%). It carries the weight of
                             the artist, so it reads as a name and
                             not as a caption -- but it stays
                             below the title's size.

                             The little chain glyph IN FRONT of it
                             says the name is a LINK (the same
                             marker the track page carries), so a
                             visitor does not have to guess that
                             it opens the profile. The icon is
                             decorative -- the accessible name is
                             the artist's name itself. --}}
                        <div class="soundTitle__secondary min-w-0 text-[1.05rem] text-zinc-500 dark:text-zinc-400">
                            <a
                                href="{{ route('persona.show', ['persona' => $track->persona->slug]) }}"
                                wire:navigate
                                class="soundTitle__username inline-flex max-w-full items-center gap-1 hover:underline"
                                data-test="track-card-soundcloud-uploader"
                            >
                                <flux:icon.link class="h-3.5 w-3.5 shrink-0 text-zinc-400 dark:text-zinc-500" data-test="track-card-soundcloud-uploader-icon" />
                                <span class="truncate">{{ $track->persona->name }}</span>
                            </a>
                        </div>
                    @endif
                    <a
                        href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
                        wire:navigate
                        class="soundTitle__title block truncate text-base font-semibold text-zinc-900 hover:underline sm:text-lg dark:text-zinc-100"
                        data-test="track-card-soundcloud-title"
                    >
                        {{ $track->title }}
                    </a>

                    {{-- time + tags on a row below the
                         title. Time is wrapped in a <time>
                         element for semantic correctness;
                         the visible text is the human-
                         readable diff via Carbon's
                         diffForHumans(). --}}
                    <div class="soundTitle__additionalContainer mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 sm:mt-1.5 dark:text-zinc-400">
                        <time
                            class="soundTitle__uploadTime"
                            title="{{ $track->created_at->toDayDateTimeString() }}"
                            datetime="{{ $track->created_at->toIso8601String() }}"
                        >
                            {{ $track->created_at->diffForHumans() }}
                        </time>

                        @if (! empty($track->tags))
                            @foreach ($track->tags as $tag)
                                <a
                                    href="{{ route('tags.show', ['tag' => $tag]) }}"
                                    wire:navigate
                                    class="soundTitle__tag inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-600"
                                    data-test="track-card-soundcloud-tag"
                                >#{{ $tag }}</a>
                            @endforeach
                        @endif
                    </div>
                </div>

                {{-- Add to queue. TOP RIGHT of the card.

                     Client-side only: it dispatches the same
                     window event the global player listens to,
                     so there is no Livewire roundtrip (and no
                     re-render of the card, which would destroy
                     the WaveSurfer instance in the waveform
                     below).

                     It lives here -- at the end of the title
                     row -- rather than in the footer action
                     row because it is a per-track action the
                     user reaches for while scanning a list,
                     and the top-right corner is where every
                     other music app puts it. --}}
                <button
                    type="button"
                    x-on:click="$dispatch('track-queued', { id: @js($track->id) })"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md px-[0.65rem] py-[0.325rem] text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                    :class="isQueued
                        ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/40 dark:text-rose-400'
                        : 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100'"
                    :aria-label="isQueued
                        ? @js(__(':title is in your queue', ['title' => $track->title]))
                        : @js(__('Add :title to queue', ['title' => $track->title]))"
                    aria-label="{{ __('Add :title to queue', ['title' => $track->title]) }}"
                    title="{{ __('Add to queue') }}"
                    data-test="track-card-soundcloud-add-to-queue"
                >
                    <svg class="h-[1.1375rem] w-[1.1375rem]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 10H3v2h11v-2zm0-4H3v2h11V6zm4 8v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4z"/></svg>
                    <span class="hidden sm:inline" x-text="isQueued ? @js(__('Queued')) : @js(__('Queue'))">{{ __('Queue') }}</span>
                </button>
            </div>
        </div>

        {{-- sound__waveform: small read-only waveform
             preview. Lazily initialised by
             `cardWaveform()` (resources/js/player/card-waveform.js)
             when the card scrolls into the viewport, so a
             profile with 12 tracks doesn't pay the cost of
             12 WaveSurfer instances on first paint. The
             factory fetches the cached peaks JSON and
             renders a `peaks: [...]` WaveSurfer (no audio
             load). When the track hasn't been processed
             yet (no waveform_path on file), or the peaks
             fetch fails, the container collapses to a thin
             placeholder strip so the card layout stays
             stable. The data-test selector is on the
             outer wrapper so the placeholder / failed
             states can be detected by tests.

             `x-data` lives on the parent `.sound__content`
             (not on this wrapper) so the play button and
             this waveform share the same Alpine scope.
             The play button's `onPlayClick()` and this
             wrapper's `onWaveformClick()` are both methods
             on the same factory.

             `wire:ignore` is here (not on `.sound__content`)
             so a Livewire roundtrip from a sibling button
             (Like / Repost / Add to queue) re-renders the
             card body normally but leaves the WaveSurfer
             instance alone. Without `wire:ignore`, clicking
             Like would diff the new card HTML, see that
             the waveform div is at a slightly different
             position, and replace it -- which destroys
             the WaveSurfer canvas, briefly leaving the
             card with no preview until the IntersectionObserver
             re-initialises the new card. With
             `wire:ignore`, the entire waveform subtree
             (including the x-ref'd canvas) is preserved
             as-is across re-renders. The wrapper is
             clickable (cursor: pointer) -- clicks dispatch
             a `seek-track` window event for the global
             player, which only acts if its current track
             id matches this card's. The local WaveSurfer
             is `interact: false` so it doesn't try to
             handle the click itself. --}}
        <div
            class="sound__waveform my-2 sm:my-3"
            data-test="track-card-soundcloud-waveform"
            data-track-id="{{ $track->id }}"
            wire:ignore
            wire:key="track-card-sc-waveform-{{ $track->id }}"
            x-on:click="onWaveformClick($event)"
        >
            <div
                class="h-10 w-full cursor-pointer"
                x-ref="waveform"
            ></div>
            {{-- Placeholder strip when the waveform
                 can't be rendered (track not yet
                 processed, or peaks fetch failed).
                 The Alpine factory sets
                 `loadFailed = true` in those cases
                 and the wrapper toggles visibility
                 via x-show. The `h-1` keeps the card
                 layout stable when neither the
                 waveform nor the placeholder is
                 showing (e.g. during the first paint
                 before Alpine hydrates). --}}
            <div
                x-show="loadFailed"
                x-cloak
                class="mt-1 h-1 w-full rounded-full bg-zinc-200 dark:bg-zinc-700"
                aria-hidden="true"
            ></div>
        </div>

        {{-- sound__footer: action buttons (like, repost,
             add to queue, share, more) on the left, plays
             count on the right. The action buttons mirror
             the SoundCloud sc-button-group pattern but
             use Flux-style icon buttons so they look
             native to the rest of the app. --}}
        <div
            class="sound__footer mt-2 flex flex-wrap items-center justify-between gap-2 sm:mt-3"
            data-test="track-card-soundcloud-footer"
        >
            <div class="sound__soundActions flex items-center gap-1">
                {{-- Like. Toggles the like via the
                     toggleLike Livewire method on the
                     profile component (which forwards
                     to App\Livewire\Actions\ToggleTrackLike).
                     The icon switches between the
                     SoundCloud heart outline (unliked)
                     and a filled heart (liked). The
                     count updates after the Livewire
                     round-trip because the component
                     refreshes the track instance. --}}
                <button
                    type="button"
                    @if (auth()->id() === null)
                        {{-- A guest gets the "sign in to continue" modal
                             instead of a like that does nothing. --}}
                        data-auth-required="like"
                    @else
                        wire:click="toggleLike({{ $track->id }})"
                    @endif
                    @click.stop
                    @class([
                        'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium transition',
                        'text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40' => $this->likedTrackIds !== null && in_array($track->id, $this->likedTrackIds, true),
                        'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100' => $this->likedTrackIds === null || ! in_array($track->id, $this->likedTrackIds, true),
                    ])
                    @if (auth()->id() === null) aria-disabled="true" @endif
                    aria-label="{{ __('Like :title', ['title' => $track->title]) }}"
                    title="{{ __('Like') }}"
                    data-test="track-card-soundcloud-like"
                >
                    @if ($this->likedTrackIds !== null && in_array($track->id, $this->likedTrackIds, true))
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                    @else
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                    @endif
                    <span class="tabular-nums" data-test="track-card-soundcloud-likes-count">{{ $track->likes_count }}</span>
                </button>

                {{-- Repost. Mirrors the Like button's
                     pattern. Self-reposts are blocked
                     at the action layer; the button is
                     disabled when the viewer is the
                     track's owner so the user gets
                     immediate visual feedback. --}}
                <button
                    type="button"
                    @if (auth()->id() === null)
                        {{-- A guest gets the "sign in to continue" modal
                             instead of a repost that does nothing. --}}
                        data-auth-required="repost"
                    @else
                        wire:click="toggleRepost({{ $track->id }})"
                    @endif
                    @click.stop
                    @if (\App\Support\ActingPersona::id() === (int) $track->persona_id) disabled @endif
                    @class([
                        'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium transition',
                        'text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/40' => $this->repostedTrackIds !== null && in_array($track->id, $this->repostedTrackIds, true),
                        'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100' => $this->repostedTrackIds === null || ! in_array($track->id, $this->repostedTrackIds, true),
                    ])
                    @if (auth()->id() === null || \App\Support\ActingPersona::id() === (int) $track->persona_id) aria-disabled="true" @endif
                    aria-label="{{ __('Repost :title', ['title' => $track->title]) }}"
                    title="{{ __('Repost') }}"
                    data-test="track-card-soundcloud-repost"
                >
                    <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M7.08 5.72L4.05 2.69 1.02 5.72l1.06 1.06 1.22-1.22V9.75c0 1.52 1.23 2.75 2.75 2.75h2v-1.5h-2c-.69 0-1.25-.56-1.25-1.25V5.56l1.22 1.22L7.08 5.72ZM11.95 13.31 8.92 10.28l1.06-1.06 1.22 1.22V5.75c0-.69-.56-1.25-1.25-1.25h-2V3h2c1.52 0 2.75 1.23 2.75 2.75v4.69l1.22-1.22 1.06 1.06-3.03 3.03Z"/></svg>
                    <span class="tabular-nums">{{ $track->reposts_count }}</span>
                </button>

                {{-- Lyrics. Opens the layout-level lyrics
                     modal (the same one the track page's
                     "Lyrics" button opens). Only shown when the
                     track actually HAS lyrics, so the feed is
                     not cluttered with an icon that opens an
                     empty box. --}}
                @if (filled($track->lyrics))
                    <button
                        type="button"
                        x-on:click="$dispatch('show-track-lyrics', { id: @js($track->id) })"
                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('Lyrics for :title', ['title' => $track->title]) }}"
                        title="{{ __('Lyrics') }}"
                        data-test="track-card-soundcloud-lyrics"
                    >
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 5h16M4 10h10M4 15h13M4 20h8"/>
                        </svg>
                    </button>
                @endif

                {{-- Edit. Owner-only management
                     action that lives on the card so
                     a track's owner can jump straight
                     from any listing (stream, library,
                     profile) into the edit modal
                     without first clicking through to
                     the track page.

                     The link targets the track page
                     with `?edit=1`; the
                     `Tracks\Show::mount()` method
                     detects the query string and
                     auto-opens the edit modal
                     (which is owned by the track page
                     -- duplicating it on every listing
                     page would be wasteful and would
                     require a separate Livewire
                     component per page just to host
                     it). A regular `<a>` (not a
                     `wire:click` Livewire call) keeps
                     the click handler cheap: it
                     navigates via `wire:navigate` so
                     the user gets a SPA-style
                     transition, and the destination
                     page does the rest.

                     A non-owner visiting the URL with
                     `?edit=1` is silently ignored --
                     `mount()` only opens the modal
                     for the owner. This means a
                     crafted URL shared with a
                     non-owner doesn't surface the
                     modal (which would be
                     confusing -- "why is this edit
                     modal showing? I don't own this
                     track").

                     `@click.stop` is NOT needed
                     here because the link is a
                     sibling of the waveform
                     container (which has `@click`
                     for the seek-track handler),
                     not a child. The waveform click
                     only fires when the user clicks
                     the waveform area; clicking the
                     edit button just navigates. --}}
                @if (auth()->user()?->can('update', $track))
                    <a
                        href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}?edit=1"
                        wire:navigate
                        @click.stop
                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('Edit :title', ['title' => $track->title]) }}"
                        title="{{ __('Edit') }}"
                        data-test="track-card-soundcloud-edit"
                    >
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.013 1.427a1.75 1.75 0 0 1 2.474 0l1.086 1.086a1.75 1.75 0 0 1 0 2.474l-8.61 8.61c-.21.21-.47.364-.756.445l-3.251.93a.75.75 0 0 1-.927-.928l.929-3.25c.081-.286.235-.547.445-.758l8.61-8.611Zm.176 4.236L2.677 14.17l-.92.331.331-.92 8.51-8.51-.41-.408Z"/></svg>
                        <span>{{ __('Edit') }}</span>
                    </a>
                @endif

                {{-- Promote. ADMIN-ONLY curation action: it
                     puts the track on the front page the
                     LOGGED-OUT visitors see. The signed-in feed
                     keeps showing the latest tracks, so this
                     flag is what curates the public face of the
                     platform.

                     The button is only rendered for the
                     viewers who hold the `promote-tracks`
                     permission (the `admin` and `super_admin`
                     roles hold it). The action re-checks the
                     permission on the server -- a hidden
                     button is not an authorization check.

                     Only a PUBLIC track can be promoted (the
                     action refuses a private one): the front
                     page renders the card, so a private track
                     there would leak its title and cover.

                     `wire:click` re-renders the card, but the
                     waveform is inside a `wire:ignore`
                     subtree, so the WaveSurfer instance
                     survives the roundtrip. --}}
                @can('promote', $track)
                    <button
                        type="button"
                        wire:click="togglePromote({{ (int) $track->id }})"
                        wire:loading.attr="disabled"
                        wire:target="togglePromote"
                        @click.stop
                        @class([
                            'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium transition',
                            'bg-amber-100 text-amber-800 hover:bg-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:hover:bg-amber-900/50' => $track->is_promoted,
                            'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100' => ! $track->is_promoted,
                        ])
                        aria-label="{{ $track->is_promoted ? __('Remove :title from the front page', ['title' => $track->title]) : __('Promote :title to the front page', ['title' => $track->title]) }}"
                        title="{{ $track->is_promoted ? __('Remove from the front page') : __('Promote to the front page') }}"
                        data-test="track-card-promote"
                    >
                        <svg
                            class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5"
                            viewBox="0 0 16 16"
                            fill="{{ $track->is_promoted ? 'currentColor' : 'none' }}"
                            stroke="currentColor"
                            stroke-width="{{ $track->is_promoted ? '0' : '1.4' }}"
                            aria-hidden="true"
                        ><path d="M8 1.5l1.9 3.9 4.3.6-3.1 3 .74 4.27L8 11.27l-3.84 2.03L4.9 9 1.8 6l4.3-.6L8 1.5z"/></svg>
                        <span>{{ $track->is_promoted ? __('Promoted') : __('Promote') }}</span>
                    </button>
                @endif

                {{-- Share. Opens the layout-level share modal
                     (link + per-network targets). The modal is
                     mounted once per layout, so the button works
                     from the track page AND from any track card.

                     The dispatch is a plain window event, so the
                     modal listens for it with Alpine (a Livewire
                     `#[On]` listener would never see it -- Livewire
                     v4 only catches events carrying its own
                     marker).

                     Private tracks are not shareable (nobody else
                     can open the link), so the button is only
                     rendered for public tracks. --}}
                @if ($track->is_public)
                    <button
                        type="button"
                        x-on:click="$dispatch('show-track-share', { id: @js($track->id) })"
                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('Share :title', ['title' => $track->title]) }}"
                        title="{{ __('Share') }}"
                        data-test="track-card-soundcloud-share"
                    >
                        <x-share-nodes-icon class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" />
                    </button>
                @endif

                {{-- More (kebab) menu. The kebab itself
                     opens an Alpine-local dropdown
                     (no Livewire roundtrip per click).
                     Each card has its own dropdown state
                     because the menu is bound to the
                     card's x-data scope, NOT a shared
                     Livewire property. The kebab is
                     always enabled (it's a discovery
                     affordance, not an action itself);
                     the menu ITEMS may or may not appear
                     based on the track's flags.

                     Currently the menu has only one item:
                     "Download", which appears iff the
                     track's `is_downloadable` flag is
                     true. The item is a BUTTON, not a
                     link: the signed URL is minted on
                     click by the global player
                     (`GlobalPlayer::mintDownload()`),
                     which also asks for the human check
                     when the visitor is an unverified
                     guest (docs/TURNSTILE.md). The URL
                     itself carries `&download=1`, which
                     flips the response from inline
                     (browser plays the audio) to
                     attachment (browser saves the
                     file to disk via
                     Content-Disposition: attachment).
                     Filename is `<slug>.<ext>` per
                     AudioStreamController.

                     The menu is closed by:
                       1. Clicking the kebab again
                          (toggle)
                       2. Pressing Escape (window listener)
                       3. Clicking outside the menu
                          (window listener with a target
                          check that excludes the
                          trigger + the panel)
                     Three close paths is necessary
                     because Alpine's x-on:click.outside
                     fires on the trigger itself, which
                     would re-open the menu in a flicker
                     loop. The custom window listener
                     is more reliable. --}}
                <div
                    class="relative"
                    x-data="trackCardMenu({
                        trackId: @js($track->id),
                        trackTitle: @js($track->title),
                        trackUploaderSlug: @js($track->persona->slug),
                        trackCoverPath: @js($track->cover_image_path),
                    })"
                    x-on:keydown.escape.window="closeMore()"
                    x-on:click.outside.window="onOutsideClick($event)"
                >
                    <button
                        type="button"
                        x-on:click="moreOpen = ! moreOpen"
                        x-bind:aria-expanded="moreOpen ? 'true' : 'false'"
                        x-bind:aria-haspopup="true"
                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('More actions for :title', ['title' => $track->title]) }}"
                        title="{{ __('More actions') }}"
                        data-test="track-card-soundcloud-more"
                        data-track-card-more-trigger
                    >
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M4 8c0-.83-.67-1.5-1.51-1.5C1.67 6.5 1 7.17 1 8s.67 1.5 1.49 1.5C3.33 9.5 4 8.83 4 8zm5.5 0c0-.83-.67-1.5-1.5-1.5S6.5 7.17 6.5 8s.67 1.5 1.5 1.5S9.5 8.83 9.5 8zm5.5 0c0-.83-.66-1.5-1.49-1.5C12.66 6.5 12 7.17 12 8s.66 1.5 1.51 1.5c.83 0 1.49-.67 1.49-1.5z"/></svg>
                    </button>
                    <div
                        x-show="moreOpen"
                        x-cloak
                        x-transition.opacity
                        class="absolute right-0 z-10 mt-1 min-w-[10rem] rounded-md border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800"
                        role="menu"
                        data-test="track-card-soundcloud-more-menu"
                        data-track-card-more-panel
                    >
                        @auth
                            {{-- "Add to playlist" opens the
                                 top-level `AddTrackModal`
                                 (mounted in the layout). The
                                 modal listens for a
                                 `show-track-playlist` window
                                 event and shows itself; the
                                 dispatch carries the track id.

                                 The item is only rendered for a
                                 signed-in account: a guest has
                                 no playlist to add to, and the
                                 menu would have to close itself
                                 behind the "sign in to continue"
                                 modal (the delegated auth
                                 listener runs in the capture
                                 phase, so the item's own
                                 handler never runs).

                                 `moreOpen = false` is set BEFORE
                                 the dispatch so the dropdown
                                 closes first, then the modal
                                 animation runs on top of the
                                 clean page. --}}
                            <button
                                type="button"
                                x-on:click="addToPlaylist()"
                                role="menuitem"
                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-700"
                                data-test="track-card-soundcloud-add-to-playlist"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M2 3a1 1 0 0 1 1-1h3a1 1 0 0 1 0 2H3v8h8V8a1 1 0 0 1 2 0v5a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3Zm11.5.5a.75.75 0 0 1 .75.75v1.25h1.25a.75.75 0 0 1 0 1.5h-1.25v1.25a.75.75 0 0 1-1.5 0V7.5h-1.25a.75.75 0 0 1 0-1.5h1.25V4.25a.75.75 0 0 1 .75-.75Z"/></svg>
                                <span>{{ __('Add to playlist') }}</span>
                            </button>

                            {{-- "Add as related track" opens the
                                 top-level `RelatedTrackModal`
                                 (mounted in the layout). The modal
                                 listens for a `show-track-related`
                                 window event and shows itself; the
                                 dispatch carries the track id.

                                 The item is only rendered for a
                                 signed-in account: a guest has no
                                 persona to relate the track to.

                                 `moreOpen = false` is set BEFORE
                                 the dispatch so the dropdown
                                 closes first, then the modal
                                 animation runs on top of the
                                 clean page. --}}
                            <button
                                type="button"
                                x-on:click="addAsRelatedTrack()"
                                role="menuitem"
                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-700"
                                data-test="track-card-soundcloud-add-as-related"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6 3.5a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5Zm0 3a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7a.5.5 0 0 1-.5-.5ZM6 10a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5Zm-3.5 4a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5Zm7 0a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5Z"/></svg>
                                <span>{{ __('Add as related track') }}</span>
                            </button>
                        @endauth

                        @if ($track->is_downloadable)
                            {{-- Click-MINTED (docs/TURNSTILE.md): the
                                 signed URL is no longer rendered into
                                 the page -- a scraper could harvest
                                 every card's href without clicking
                                 anything. The button dispatches
                                 `track-download-request`; the global
                                 player mints (and asks for the human
                                 check first, when the visitor is an
                                 unverified guest). --}}
                            <button
                                type="button"
                                x-on:click="downloadTrack()"
                                role="menuitem"
                                class="flex w-full items-center gap-2 px-3 py-1.5 text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-700"
                                data-test="track-card-soundcloud-download"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 12.5 3.5 8l1.06-1.06L7 9.38V1h2v8.38l2.44-2.44L12.5 8 8 12.5ZM2 14h12v1.5H2V14Z"/></svg>
                                <span>{{ __('Download') }}</span>
                            </button>
                        @endif

                        @auth
                            {{-- "Post to community" opens the
                                 top-level
                                 `PostTrackToCommunityModal`
                                 (mounted in the layout). The
                                 modal listens for a
                                 `post-track-to-community` window
                                 event and shows itself. We
                                 dispatch with the track id and a
                                 few display fields so the
                                 modal header can preview the
                                 track without re-querying it.

                                 The dispatch uses `detail:`
                                 (Alpine's window event) so the
                                 same payload shape is available
                                 to non-Livewire listeners too
                                 (analytics, future features).

                                 `moreOpen = false` is set BEFORE
                                 the dispatch so the dropdown
                                 closes first, then the modal
                                 animation runs on top of the
                                 clean page. --}}
                            <button
                                type="button"
                                x-on:click="postToCommunity()"
                                role="menuitem"
                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-700"
                                data-test="track-card-soundcloud-post-to-community"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M2 4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4Zm2 0v8h8V4H4Zm1.5 4a.5.5 0 0 1 .5-.5h1.25V6.25a.5.5 0 0 1 1 0V7.5H9.5a.5.5 0 0 1 0 1H8.25v1.25a.5.5 0 0 1-1 0V8.5H6a.5.5 0 0 1-.5-.5Z"/></svg>
                                <span>{{ __('Post to community') }}</span>
                            </button>
                        @endauth
                    </div>
                </div>
            </div>

            <div class="sound__soundStats flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400">
                <svg class="h-3 w-3" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M12.32 7.58a.5.5 0 0 1 0 .85l-6.56 4.1A.5.5 0 0 1 5 12.1V3.9a.5.5 0 0 1 .77-.42l6.55 4.1Z"/></svg>
                <span class="sr-only">{{ __('Plays') }}</span>
                <span class="tabular-nums" data-test="track-card-soundcloud-plays" x-text="playCount">{{ (int) $track->plays_count }}</span>
                <span aria-hidden="true" class="text-zinc-300 dark:text-zinc-600">·</span>
                <svg class="h-3 w-3" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M2 3.5C2 2.67 2.67 2 3.5 2h9c.83 0 1.5.67 1.5 1.5v7c0 .83-.67 1.5-1.5 1.5H6.41l-2.7 2.7A.5.5 0 0 1 2.9 14V3.5z"/></svg>
                <span class="sr-only">{{ __('Comments') }}</span>
                <span class="tabular-nums" data-test="track-card-soundcloud-comments">{{ $track->comments_count }}</span>
            </div>
        </div>

        {{-- sound__commentForm: inline single-line comment form
             (SoundCloud-style). Sits at the bottom of every
             card so the viewer can write a comment without
             leaving the profile page.

             State management is intentionally Alpine-local
             (NOT `wire:model.live.debounce.150ms` like the
             track-page composer) so:
               1. Each card's input is independent -- a
                  single Livewire `newCommentBody` property
                  would be shared across all cards on the
                  page (one per track) and the form would
                  "remember" the last-typed value across
                  navigations.
               2. No network roundtrip on every keystroke.
                  A profile page can render dozens of
                  cards; binding each to Livewire would
                  hammer the server.
               3. The card's WaveSurfer instance is
                  peaks-only (`interact: false`) and the
                  global player is the audio source, so
                  there's no Livewire-driven re-render of
                  the card body that would clobber the
                  textarea mid-typing.

             On submit the local `body` is sent to
             `postCommentFromCard` on the parent Livewire
             component, which forwards to
             `App\Livewire\Actions\PostComment::post()`.
             That action throws `ValidationException` on
             bad input; the form's `@submit.prevent` ensures
             the browser doesn't navigate to a 419/422
             page, and the `wire:loading.attr="disabled"`
             on the submit button gives visual feedback
             while the roundtrip is in flight. The
             `:disabled="! body.trim()"` is the primary
             guard (the action's `required` rule is
             belt-and-braces).

             The form is hidden for guests (`@auth`).
             The action layer also throws if a guest
             hand-crafts a call -- defence in depth.

             `@js((int) $track->id)` is cast to int so
             the value roundtrips as a JS number, not a
             string, and matches the `(int) $track->id`
             typehint on `postCommentFromCard(int $trackId, ...)`.
             The local `$body` initial value is `''` so
             the submit button starts in its disabled
             state on first render (otherwise the
             `x-model` wouldn't initialise and `:disabled`
             would be `false` until the user typed
             something). --}}
        @auth
            <form
                x-data="trackCardComment({ trackId: @js((int) $track->id) })"
                x-on:submit.prevent="submit()"
                class="sound__commentForm mt-1 flex items-center gap-2"
                data-test="track-card-soundcloud-comment-form"
                data-track-id="{{ $track->id }}"
            >
                <div class="shrink-0" data-test="track-card-soundcloud-comment-avatar">
                    @if (auth()->user()->avatar_path)
                        <img
                            src="{{ \App\Support\StorageUrl::public(auth()->user()->avatar_path, auth()->user()->avatarVersion()) }}"
                            alt="{{ auth()->user()->name }}"
                            class="h-7 w-7 rounded-full object-cover"
                        />
                    @else
                        <span
                            class="flex h-7 w-7 items-center justify-center rounded-full bg-rose-500 text-[10px] font-semibold text-white"
                            aria-hidden="true"
                        >{{ collect(explode(' ', auth()->user()->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}</span>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5">
                        <input
                            type="text"
                            x-model="body"
                            x-on:keydown.enter.prevent="submit()"
                            maxlength="2000"
                            autocomplete="off"
                            placeholder="{{ __('Write a comment') }}"
                            :disabled="submitting"
                            :aria-invalid="error ? 'true' : 'false'"
                            class="min-w-0 flex-1 rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-rose-500 focus:outline-none focus:ring-1 focus:ring-rose-500 disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:placeholder:text-zinc-500"
                            data-test="track-card-soundcloud-comment-input"
                        />
                        <button
                            type="submit"
                            :disabled="! body.trim() || submitting"
                            wire:loading.attr="disabled"
                            wire:target="postCommentFromCard"
                            class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-zinc-500 transition hover:bg-zinc-100 hover:text-rose-500 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-zinc-500 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-rose-400"
                            :title="body.trim() ? '{{ __('Post comment') }}' : '{{ __('Write a comment to post') }}'"
                            data-test="track-card-soundcloud-comment-submit"
                        >
                            <span wire:loading.remove wire:target="postCommentFromCard">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.0808 4.08454c.0817-.26553.0099-.55446-.1865-.7509-.1964-.19644-.4854-.2682-.7509-.1865L1.75863 8.80399c-.2994.09213-.51001.36063-.52817.67336-.01816.31273.15995.60385.44668.72995l8.57186 3.7716 3.7716 8.5719c.1262.2867.4173.4648.73.4467.3127-.0182.5812-.2288.6734-.5282l5.6568-18.38476ZM10.6505 12.5168 4.12458 9.64541 19.2305 4.99743l-4.648 15.10597-2.8714-6.526 3.3496-3.3495L14 9.16725l-3.3495 3.34955Z"/></svg>
                            </span>
                            <span wire:loading wire:target="postCommentFromCard">
                                <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                            </span>
                        </button>
                    </div>
                    <p
                        x-show="error"
                        x-cloak
                        class="mt-1 text-[10px] text-rose-600 dark:text-rose-400"
                        x-text="error"
                        data-test="track-card-soundcloud-comment-error"
                    ></p>
                </div>
            </form>
        @endauth
    </div>
</div>
