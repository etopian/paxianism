<div
    x-data="globalPlayer()"
    data-like-label="{{ __('Like') }}"
    data-unlike-label="{{ __('Unlike') }}"
    {{-- The human-check gate marker: "1" while THIS session still owes
         the Turnstile check (enabled + guest + no session flag). The
         Alpine player reads it in init() and holds playback back until
         the gate is passed -- the server only gates the MINT, so the
         client is what keeps an unverified guest from fetching audio. --}}
    data-audio-gate="{{ \App\Support\Turnstile::gated() ? '1' : '0' }}"
    {{-- Whether THIS deployment carries the nginx direct-delivery
         location (`/audiofile/...`, the `audio_token` secure_link).
         A payload rendered while the visitor was not eligible for the
         cookie (a guest before the human check) carries no direct
         URL; with this marker on, the player asks the server for one
         when the payload lacks it (`GlobalPlayer::audioFileUrl()`),
         so a guest who just passed the gate switches to nginx's
         delivery WITHOUT a reload. "0" means the player never spends
         a round trip on it. --}}
    data-audio-direct="{{ \App\Support\AudioToken::enabled() ? '1' : '0' }}"
    x-init="init()"
    x-on:track-selected.window="playTrack($event.detail)"
    x-on:track-resumed.window="resume()"
    x-on:turnstile-verified.window="_retryAfterGate()"
    data-test="global-player-root"
    class="fixed inset-x-0 bottom-0 z-40"
>
    <template x-if="currentTrack">
        {{-- The bar is the site's ROSE, kept dark so it reads
             as a slab: rose-600 in light mode, rose-700 in the
             dark. Every button on it is a white pill with a
             rose glyph -- an active preference flips the whole
             button to a rose-900 fill with a white glyph, deep
             enough to stay visible on either slab. The focus
             rings are white (rose-on-rose would vanish). --}}
        <div
            class="pointer-events-auto relative w-full bg-rose-600 shadow-[0_-4px_12px_-4px_rgba(0,0,0,0.08)] dark:bg-rose-700"
            data-test="global-player"
            role="region"
            aria-label="Audio player"
            tabindex="0"
            x-on:keydown.space.prevent="togglePlay"
            x-on:keydown.k.prevent="togglePlay"
            x-on:keydown.arrow-left.prevent="seekBy(-5)"
            x-on:keydown.arrow-right.prevent="seekBy(5)"
        >
            {{-- The track's progress as a 3px line along the TOP
                 edge of the slab: the always-visible indicator,
                 on mobile too (the seek bar in the middle column
                 is desktop-only). It is decorative and
                 click-transparent -- the seek bar owns the
                 interaction. Purple, the one colour neither the
                 rose slab nor the zinc page uses. --}}
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-[3px]"
                aria-hidden="true"
                data-test="global-player-top-progress"
            >
                <div class="h-full bg-purple-500" :style="progressFillStyle"></div>
            </div>
            <div class="mx-auto flex h-[2.75rem] lg:h-12 max-w-7xl items-center gap-2 px-3">

                {{-- The transport controls (previous, play/pause,
                     next) sit in the CENTER of the bar on mobile:
                     the shuffle/repeat zone on their left and the
                     like/queue zone on their right are both
                     `flex-1`, so the trio sits exactly in the
                     middle. On desktop the wrappers dissolve
                     (`lg:contents`) and the buttons flow in the
                     flat order the desktop bar has always had.
                     Prev and next wear the play button's filled
                     palette, one size step down. --}}
                <div class="order-2 flex shrink-0 items-center gap-2 lg:order-none lg:contents">
                    <button
                        type="button"
                        x-on:click="previous()"
                        :disabled="! currentTrack"
                        class="flex h-[1.95rem] w-[1.95rem] lg:h-6 lg:w-6 shrink-0 items-center justify-center rounded-full bg-white text-rose-600 transition hover:bg-rose-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:opacity-30 disabled:hover:bg-white"
                        aria-label="Previous track"
                        title="{{ __('Previous track') }}"
                        data-test="global-player-previous"
                    >
                        <svg class="h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M6 6h2v12H6zm3.5 6l8.5 6V6z"/>
                        </svg>
                    </button>

                    {{-- The play/pause toggle sits BETWEEN previous
                         and next -- the standard transport order. --}}
                    <button
                        type="button"
                        x-on:click="togglePlay"
                        class="flex h-[2.275rem] w-[2.275rem] lg:h-7 lg:w-7 shrink-0 items-center justify-center rounded-full bg-white text-rose-600 transition hover:bg-rose-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                        :aria-label="isLoading ? @js(__('Loading')) : (isPlaying ? @js(__('Pause')) : @js(__('Play')))"
                        :aria-pressed="isPlaying ? 'true' : 'false'"
                        :title="isLoading ? @js(__('Loading')) : (isPlaying ? @js(__('Pause')) : @js(__('Play')))"
                        data-test="global-player-toggle"
                    >
                        {{-- Single icon at a time. `<template
                             x-if>` adds / removes the SVG from
                             the DOM based on `isPlaying`, so
                             the source markup is honest
                             (one icon, not two with the
                             inactive one `display: none`)
                             and there's no first-paint flash
                             of the play icon before Alpine
                             hydrates and evaluates `x-show`.
                             The same pattern is used on the
                             SoundCloud track card's play
                             button. --}}
                        <template x-if="isLoading">
                            <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                        </template>
                        <template x-if="! isLoading && ! isPlaying">
                            <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M8 5v14l11-7z"/>
                            </svg>
                        </template>
                        <template x-if="! isLoading && isPlaying">
                            <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                            </svg>
                        </template>
                    </button>

                    <button
                        type="button"
                        x-on:click="next()"
                        :disabled="currentIndex < 0 || currentIndex >= queue.length - 1"
                        class="flex h-[1.95rem] w-[1.95rem] lg:h-6 lg:w-6 shrink-0 items-center justify-center rounded-full bg-white text-rose-600 transition hover:bg-rose-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:opacity-30 disabled:hover:bg-white"
                        aria-label="Next track"
                        title="{{ __('Next track') }}"
                        data-test="global-player-next"
                    >
                        <svg class="h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M6 18l8.5-6L6 6v12zM16 6h2v12h-2z"/>
                        </svg>
                    </button>
                </div>


                {{-- The middle column (title, artist, follow,
                     waveform, seek bar) is HIDDEN below `lg`:
                     on a phone the bar is transport controls only,
                     so the +30% controls fit without crowding and
                     the bar can hug them. Desktop keeps everything. --}}
                <div class="min-w-0 hidden lg:block flex-1">
                    <div class="flex items-baseline gap-2 truncate">
                        {{-- The title links to the track page. The URL
                             comes from the SERVER (`trackUrl()`), so
                             it is right even when the track was
                             picked on another page -- and a track
                             the viewer may not see keeps a plain
                             title instead of a broken link. --}}
                        <template x-if="trackUrl">
                            <a
                                :href="trackUrl"
                                wire:navigate
                                class="truncate text-[1.1375rem] leading-5 lg:text-sm font-medium text-white hover:underline"
                                x-text="currentTrack.title"
                                data-test="global-player-title-link"
                            ></a>
                        </template>
                        <template x-if="! trackUrl">
                            <span class="truncate text-[1.1375rem] leading-5 lg:text-sm font-medium text-white" x-text="currentTrack.title"></span>
                        </template>
                        <span class="truncate text-[0.975rem] leading-4 lg:text-xs text-rose-100" x-text="currentTrack.artist"></span>
                    </div>

                    <div
                        x-ref="waveform"
                        class="hidden"
                        data-test="global-player-waveform"
                        aria-hidden="true"
                    ></div>

                    <div class="mt-0.5 flex items-center gap-2" data-test="global-player-progress">
                        <span class="shrink-0 text-[0.975rem] leading-4 lg:text-xs tabular-nums text-rose-100" x-text="formatTime(position)" data-test="global-player-progress-position"></span>

                        <div
                            class="group relative h-[0.325rem] lg:h-1 flex-1 cursor-pointer overflow-visible rounded-full bg-white/30"
                            role="slider"
                            :aria-valuemin="0"
                            :aria-valuemax="duration || 0"
                            :aria-valuenow="position || 0"
                            :aria-valuetext="progressAriaText"
                            aria-label="Seek"
                            x-on:click="_seekFromClick($event)"
                            data-test="global-player-progress-bar"
                        >
                            <div
                                class="absolute inset-y-0 left-0 rounded-full bg-white"
                                :style="progressFillStyle"
                                data-test="global-player-progress-fill"
                            ></div>
                            <div
                                class="pointer-events-none absolute top-1/2 h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-rose-600 bg-white shadow-sm transition-transform group-hover:scale-110"
                                :style="progressHandleStyle"
                                data-test="global-player-progress-handle"
                            ></div>
                        </div>

                        <span class="shrink-0 text-[0.975rem] leading-4 lg:text-xs tabular-nums text-rose-100" x-text="formatTime(duration)" data-test="global-player-progress-duration"></span>
                    </div>
                </div>

                {{-- Shuffle and repeat are the LEFT flank on
                     mobile: their zone is `flex-1`, balancing the
                     like/queue zone on the right so the transport
                     trio between them sits centered. On desktop
                     the wrapper dissolves (`lg:contents`) and the
                     component lands back at the end of the bar,
                     next to the Queue button. The same buttons
                     are in the queue panel (see
                     `resources/views/components/player-mode-buttons.blade.php`). --}}
                <div class="order-1 flex flex-1 items-center gap-2 lg:order-none lg:contents">
                    <x-player-mode-buttons />
                </div>

                {{-- Like and Queue are the RIGHT flank on mobile:
                     their zone is `flex-1` with the buttons
                     justified to the end, balancing the
                     shuffle/repeat zone on the left. On desktop
                     the wrapper dissolves (`lg:contents`) and the
                     two buttons sit flat in the row, like they
                     always have. --}}
                <div class="order-3 flex flex-1 items-center justify-end gap-2 lg:order-none lg:contents">
                    <button
                        type="button"
                        @if (auth()->guest())
                            {{-- A guest gets the "sign in to continue" modal
                                 instead of a like that does nothing. --}}
                            data-auth-required="like"
                        @else
                            x-on:click="toggleLike()"
                        @endif
                        class="inline-flex h-[1.95rem] lg:h-6 shrink-0 items-center gap-1 rounded-md bg-white px-1.5 text-[0.975rem] leading-4 lg:text-xs font-medium text-rose-600 transition hover:bg-rose-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:hover:bg-white"
                        :class="liked ? 'text-rose-500' : ''"
                        :aria-label="likeLabel"
                        :aria-pressed="liked ? 'true' : 'false'"
                        aria-label="{{ __('Like the track that is playing') }}"
                        :title="liked ? @js(__('Unlike')) : @js(__('Like'))"
                        data-test="global-player-like"
                    >
                        {{-- ONE icon at a time: the filled heart while
                             the track is liked, the outline otherwise.
                             `<template x-if>` keeps the inactive icon
                             out of the DOM. --}}
                        <template x-if="liked">
                            <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                            </svg>
                        </template>
                        <template x-if="! liked">
                            <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                            </svg>
                        </template>
                        <span
                            class="tabular-nums"
                            x-show="likesCount > 0"
                            x-cloak
                            data-test="global-player-likes-count"
                            x-text="likesCount"
                        ></span>
                    </button>

                    {{-- Follow the artist of the track that is
                         playing. The state comes from the SERVER
                         (`artistState()`), so the button is right
                         even when the track was picked on another
                         page. It is hidden for one's own track
                         (you cannot follow yourself) and disabled
                         for a guest.

                         It sits RIGHT of the heart, in the action
                         zone of the bar -- the actions of the
                         track that is playing belong together.
                         It is hidden below `lg`: on a phone the bar
                         is transport controls only. --}}
                    <button
                        type="button"
                        x-show="artistId && ! artistIsSelf"
                        x-cloak
                        @if (auth()->guest())
                            {{-- A guest gets the "sign in to continue"
                                 modal instead of a follow that does
                                 nothing. --}}
                            data-auth-required="follow"
                        @else
                            x-on:click="toggleArtistFollow()"
                        @endif
                        :aria-pressed="followingArtist ? 'true' : 'false'"
                        :aria-label="followLabel"
                        :title="followingArtist ? 'Unfollow' : 'Follow'"
                        class="hidden lg:inline-flex lg:h-6 shrink-0 items-center gap-1 rounded-md px-1.5 text-[14.3px] leading-4 lg:text-[11px] font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:cursor-not-allowed disabled:opacity-50"
                        :class="followingArtist
                            ? 'bg-rose-900 text-white hover:bg-rose-800'
                            : 'bg-white text-rose-600 hover:bg-rose-100'"
                        data-test="global-player-follow"
                    >
                        <template x-if="followingArtist">
                            <svg class="h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M9 12l2 2 4-4m5.5-2A9.5 9.5 0 1 1 3 12a9.5 9.5 0 0 1 16.5-6z"/>
                            </svg>
                        </template>
                        <template x-if="! followingArtist">
                            <svg class="h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path d="M15 19v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" stroke-linecap="round" stroke-linejoin="round"/>
                                <circle cx="8.5" cy="7" r="4"/>
                                <path d="M20 8v6m3-3h-6" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </template>
                        <span x-text="followingArtist ? 'Following' : 'Follow'"></span>
                    </button>

                    <button
                        type="button"
                        x-on:click="openQueue()"
                        class="relative flex h-[1.95rem] lg:h-6 shrink-0 items-center gap-1 rounded-md bg-white px-2 text-[0.975rem] leading-4 lg:text-xs font-medium text-rose-600 transition hover:bg-rose-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                        aria-label="Open queue"
                        title="{{ __('Queue') }}"
                        data-test="global-player-queue-button"
                    >
                        <svg class="h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M3 10h11v2H3zm0-4h11v2H3zm0 8h7v2H3zm14-1.5l5 3-5 3z"/>
                        </svg>
                        <span class="hidden sm:inline">Queue</span>
                        {{-- The count pill sits INSIDE the white
                             button, so it carries the slab's rose
                             with a white number. --}}
                        <span
                            x-show="queue.length > 0"
                            x-cloak
                            class="rounded-full bg-rose-600 px-1.5 text-[13px] lg:text-[10px] font-semibold tabular-nums text-white"
                            x-text="queue.length"
                            data-test="global-player-queue-count"
                        ></span>
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- The Turnstile gate (docs/TURNSTILE.md). Rendered whenever
         the check is ON (`Turnstile::enabled()`); SHOWN ON PAGE
         LOAD when the server rendered this page with the gate up
         (the `data-audio-gate="1"` marker on the root above -- the
         gate module's init() reads it), so the guest solves the
         check long before the first play instead of being stopped
         by it. The `turnstile-required` event -- dispatched when a
         play or download was refused for an unverified guest --
         remains as the catch-up path (a play that arrives before
         the widget was solved). A signed-in account never sees it.
         When the visitor solves the widget, the gate module calls
         `$wire.verifyHuman(token)` and dispatches
         `turnstile-verified` -- the listener on the root above
         clears the gate and warms the page's direct audio URLs.

         TWO THINGS KEEP THE WIDGET ALIVE:

         - `wire:ignore`. This component re-renders on every queue /
           like / mint round trip, and a morph that replaces the
           widget's DOM behind Cloudflare's back orphans the
           iframe: `Cannot find Widget cf-chl-widget-…` plus a
           `postMessage … target origin does not match the
           recipient window's origin` in the console. Livewire's
           morph SKIPS a `wire:ignore` element entirely.
         - The strip is rendered for every state of the session
           (`enabled()`, not `gated()`). `wire:ignore` stops a
           morph from UPDATING the strip, not from REMOVING it, so
           a block that disappears from the server HTML the moment
           `verifyHuman()` marks the session would take the widget
           down with it. Hidden + `x-cloak` means it costs nothing
           until the server says the visitor owes a check. --}}
    @if (\App\Support\Turnstile::enabled())
        <div
            wire:ignore
            x-data="turnstileGate"
            x-show="active"
            x-cloak
            x-on:turnstile-required.window="show()"
            class="pointer-events-auto fixed inset-x-0 bottom-[3.25rem] z-50 mx-auto flex max-w-md justify-center px-3 lg:bottom-12"
            data-sitekey="{{ \App\Support\Turnstile::sitekey() }}"
            data-test="turnstile-gate"
        >
            <div class="w-full rounded-xl border border-zinc-200 bg-white p-4 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                <p class="mb-2 text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('One quick check before the music plays') }}
                </p>
                <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('This keeps the bots away from the artists\' music. It runs once; after it, playback and downloads start straight away.') }}
                </p>
                <div x-ref="box"></div>
            </div>
        </div>
    @endif

    {{-- Queue panel. Bound to `$wire.showQueue` so the modal
         opens/closes via Livewire state. Reads the queue from
         `$wire.queue` directly so it always shows the current
         server state, not the Alpine-mirrored copy.

         "Which track is playing" is CLIENT-side state -- the
         player is an Alpine instance, the server only knows
         what is queued -- so the panel marks the current row
         with Alpine bindings (`isCurrent(id)`) instead of a
         server-rendered attribute. The panel is rendered
         inside the player's `x-data` scope, so those helpers
         are one call away.

         The row of the current track is highlighted (rose
         background + ring), labelled "Now playing" and gets a
         little equalizer animation. When the track that is
         playing is NOT part of the queue (the queue was
         cleared while the track kept playing), a separate
         strip at the top says so -- otherwise the panel would
         show nothing about what is playing. --}}
    <flux:modal wire:model="showQueue" class="max-w-lg" name="queue-modal">
    <div data-test="queue-panel">
        <div class="mb-4 flex items-start justify-between gap-4 pr-8">
            <div class="min-w-0">
                <flux:heading size="lg">Queue</flux:heading>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" data-test="queue-panel-count">
                    {{ count($queue) }} {{ count($queue) === 1 ? __('track') : __('tracks') }}
                    @if ($this->queueDurationLabel() !== '')
                        <span aria-hidden="true">·</span>
                        <span data-test="queue-panel-duration">{{ $this->queueDurationLabel() }}</span>
                    @endif
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                {{-- The same shuffle / repeat buttons as in the
                     player bar -- the panel is the place where
                     the user thinks about the order of the
                     queue, so the playback modes belong here
                     too. They read and write the same Alpine
                     state, so both surfaces always agree. --}}
                <x-player-mode-buttons context="panel" />

                @if (count($queue) > 0)
                    {{-- Save the queue as a playlist. The form
                         unfolds right below the header.

                         Only for signed-in visitors: a playlist
                         belongs to an account, and a guest's
                         queue lives in the session. --}}
                    @auth
                        <button
                            type="button"
                            wire:click="openSavePlaylistForm"
                            class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            data-test="queue-panel-save-as-playlist"
                        >
                            <flux:icon.bookmark class="h-3.5 w-3.5" />
                            {{ __('Save as playlist') }}
                        </button>
                    @endauth

                    <button
                        type="button"
                        wire:click="clearQueue"
                        class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        data-test="queue-panel-clear"
                    >
                        <flux:icon.trash class="h-3.5 w-3.5" />
                        {{ __('Clear') }}
                    </button>
                @endif
            </div>
        </div>

        {{-- The "save as playlist" form. It lives inside the queue
             panel, right under the header, so the user sees what
             they are about to save. --}}
        @if ($showSavePlaylistForm)
            <div
                class="mb-4 space-y-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800"
                data-test="queue-panel-save-playlist-form"
                wire:key="queue-save-playlist-form"
            >
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-medium">{{ __('Save the queue as a playlist') }}</p>
                    <button
                        type="button"
                        wire:click="cancelSavePlaylist"
                        class="text-zinc-400 transition hover:text-zinc-600 dark:hover:text-zinc-200"
                        aria-label="{{ __('Cancel') }}"
                        data-test="queue-panel-save-playlist-cancel"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                        </svg>
                    </button>
                </div>

                <label for="queue-playlist-title" class="sr-only">{{ __('Playlist title') }}</label>
                <input
                    id="queue-playlist-title"
                    type="text"
                    wire:model="playlistTitle"
                    maxlength="255"
                    placeholder="{{ __('Playlist title') }}"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                    data-test="queue-panel-save-playlist-title"
                />

                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ trans_choice('{1} :count track in the queue will be added.|[2,*] :count tracks in the queue will be added.', count($queue), ['count' => count($queue)]) }}
                </p>

                @if ($this->queueHasPrivateTracks())
                    <label class="flex items-start gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <input
                            type="checkbox"
                            wire:model="playlistIsPublic"
                            disabled
                            class="mt-0.5 rounded border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                            data-test="queue-panel-save-playlist-public"
                        />
                        <span>
                            {{ __('Public') }}
                            <span class="block text-zinc-400 dark:text-zinc-500">
                                {{ __('This queue contains a private track, so the playlist stays private.') }}
                            </span>
                        </span>
                    </label>
                @else
                    <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
                        <input
                            type="checkbox"
                            wire:model="playlistIsPublic"
                            class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                            data-test="queue-panel-save-playlist-public"
                        />
                        <span>{{ __('Public') }}</span>
                    </label>
                @endif

                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cancelSavePlaylist"
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        data-test="queue-panel-save-playlist-cancel-button"
                    >
                        <flux:icon.x-mark class="h-4 w-4" />
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="saveQueueAsPlaylist"
                        class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500"
                        data-test="queue-panel-save-playlist-submit"
                    >
                        <flux:icon.check class="h-4 w-4" />
                        {{ __('Save playlist') }}
                    </button>
                </div>
            </div>
        @endif

        {{-- The "now playing" strip.

             It appears when the track that is playing is NOT in
             the queue -- the queue was cleared, or its entry was
             removed -- so the user still sees what is playing.

             An EMPTY queue is the exception: that is what the
             "Clear" button means, and the panel then shows
             nothing but its empty state. --}}
        <div
            x-show="currentTrack && ! isQueued(currentTrack.id) && queue.length > 0"
            x-cloak
            class="mb-3 flex items-center gap-3 rounded-lg border border-rose-200 bg-rose-50/70 p-2 dark:border-rose-900 dark:bg-rose-950/40"
            data-test="queue-panel-now-playing"
        >
            <template x-if="hasCover">
                <img
                    x-bind:src="currentTrack.cover_url"
                    alt=""
                    class="h-10 w-10 shrink-0 rounded object-cover"
                />
            </template>
            <template x-if="! hasCover">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                    <flux:icon.musical-note class="h-5 w-5" />
                </span>
            </template>

            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100" x-text="currentTitle"></p>
                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="font-semibold uppercase tracking-wide text-rose-600 dark:text-rose-400">{{ __('Now playing') }}</span>
                    <span aria-hidden="true">·</span>
                    <span x-text="currentArtist"></span>
                </p>
            </div>

            <span
                class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400"
                x-text="formatDuration(currentDurationMs)"
                data-test="queue-panel-now-playing-duration"
            ></span>

            <span class="flex h-3 shrink-0 items-end gap-0.5" aria-hidden="true">
                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
            </span>
        </div>

        @if (empty($queue))
            <p class="rounded-md border border-dashed border-zinc-200 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400" data-test="queue-panel-empty">
                Your queue is empty. Hit <span class="font-medium">Add to queue</span> on any track to start building one.
            </p>
        @else
            {{-- The items carry a margin (`mx-2 my-1`): the list is a
                 scroll container, so an item flush against its edge
                 has its ring clipped -- the current item's rose
                 border used to lose its left edge. The margin moves
                 the items away from the clip edge. --}}
            <ol class="max-h-96 space-y-1 overflow-y-auto" data-test="queue-panel-list">
                @foreach ($queue as $index => $item)
                    <li
                        wire:key="queue-item-{{ $item['queue_item_id'] ?? $item['id'] }}"
                        class="group relative mx-2 my-1 flex cursor-grab items-center gap-2 rounded-md p-2 active:cursor-grabbing"
                        x-bind:class="[
                            isCurrent({{ $item['id'] }}) ? 'bg-rose-50 ring-1 ring-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:ring-rose-900 dark:hover:bg-rose-950/60' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/50',
                            queueDragId === {{ $item['queue_item_id'] ?? $item['id'] }} ? 'opacity-40' : '',
                        ]"
                        x-bind:aria-current="isCurrent({{ $item['id'] }}) ? 'true' : null"
                        data-test="queue-panel-item"
                        data-track-id="{{ $item['id'] }}"
                        {{-- Drag & drop re-ordering. The row is the drag
                             source; the drop is handled in JavaScript
                             and the new order is persisted by the
                             server (`reorderQueue`). --}}
                        draggable="true"
                        x-on:dragstart="onQueueDragStart($event, {{ $item['queue_item_id'] ?? $item['id'] }})"
                        x-on:dragover.prevent="onQueueDragOver($event, {{ $item['queue_item_id'] ?? $item['id'] }})"
                        x-on:drop.prevent="onQueueDrop($event, {{ $item['queue_item_id'] ?? $item['id'] }})"
                        x-on:dragend="onQueueDragEnd()"
                    >
                        {{-- The drop indicator: a rose line above or
                             below the row the dragged item would land
                             on. --}}
                        <span
                            aria-hidden="true"
                            x-show="queueDropTargetId === {{ $item['queue_item_id'] ?? $item['id'] }} && queueDropPosition === 'before'"
                            class="pointer-events-none absolute -top-1 left-0 right-0 h-0.5 rounded-full bg-rose-500"
                        ></span>
                        <span
                            aria-hidden="true"
                            x-show="queueDropTargetId === {{ $item['queue_item_id'] ?? $item['id'] }} && queueDropPosition === 'after'"
                            class="pointer-events-none absolute -bottom-1 left-0 right-0 h-0.5 rounded-full bg-rose-500"
                        ></span>

                        {{-- The play button sits ON the cover: pressing
                             the row's text does not play anything. When
                             the row IS the track that is playing, the
                             button turns into a pause button (and
                             pauses the music) instead of starting the
                             track over. --}}
                        <button
                            type="button"
                            x-on:click="onQueueItemPlay({{ $item['id'] }})"
                            class="relative flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center overflow-hidden rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                            :aria-label="isCurrentLoading({{ $item['id'] }}) ? @js(__('Loading :title', ['title' => $item['title']])) : ((isCurrent({{ $item['id'] }}) && isPlaying) ? @js(__('Pause :title', ['title' => $item['title']])) : @js(__('Play :title', ['title' => $item['title']])))"
                            :title="isCurrentLoading({{ $item['id'] }}) ? @js(__('Loading')) : ((isCurrent({{ $item['id'] }}) && isPlaying) ? @js(__('Pause')) : @js(__('Play')))"
                            data-test="queue-panel-item-play"
                        >
                            @if (! empty($item['cover_image_path']))
                                <img
                                    src="{{ \App\Support\StorageUrl::public($item['cover_image_path']) }}"
                                    alt=""
                                    class="h-10 w-10 object-cover"
                                    draggable="false"
                                    loading="lazy"
                                />
                            @else
                                <span class="flex h-10 w-10 items-center justify-center bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                                    <flux:icon.musical-note class="h-5 w-5" />
                                </span>
                            @endif

                            <span class="absolute inset-0 flex items-center justify-center bg-zinc-900/30">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-rose-500 text-white shadow-md">
                                    {{-- ONE icon at a time: the pause bars
                                         while the track is playing, the
                                         play triangle otherwise, and a
                                         spinner while this row's track is
                                         buffering. `<template x-if>` (not
                                         `x-show`) keeps the inactive icon
                                         out of the DOM. --}}
                                    <template x-if="isCurrentLoading({{ $item['id'] }})">
                                        <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                        </svg>
                                    </template>
                                    <template x-if="! isCurrentLoading({{ $item['id'] }}) && isCurrent({{ $item['id'] }}) && isPlaying">
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                                        </svg>
                                    </template>
                                    <template x-if="! isCurrentLoading({{ $item['id'] }}) && ! (isCurrent({{ $item['id'] }}) && isPlaying)">
                                        <svg class="h-3 w-3 translate-x-px" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M8 5v14l11-7z"/>
                                        </svg>
                                    </template>
                                </span>
                            </span>
                        </button>

                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $item['title'] }}
                            </span>
                            <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                                <span
                                    class="font-semibold uppercase tracking-wide text-rose-600 dark:text-rose-400"
                                    x-show="isCurrent({{ $item['id'] }})"
                                    data-test="queue-panel-item-now-playing"
                                >{{ __('Now playing') }}</span>
                                <span x-show="isCurrent({{ $item['id'] }})" aria-hidden="true">·</span>
                                <span>{{ $item['artist'] }}</span>
                            </span>
                        </span>

                        <span class="flex shrink-0 items-center gap-1">
                            <span class="flex h-3 items-end gap-0.5" x-show="isCurrent({{ $item['id'] }})" aria-hidden="true">
                                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
                                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
                                <span class="equalizer-bar h-3 w-0.5 rounded-full bg-rose-500"></span>
                            </span>

                            <span
                                class="w-10 text-right text-xs tabular-nums text-zinc-500 dark:text-zinc-400"
                                data-test="queue-panel-item-duration"
                            >{{ $this->durationLabel($item['duration_ms']) }}</span>
                        </span>

                        {{-- The row's actions are ALWAYS visible:
                             they used to fade in on hover, which
                             meant they were invisible until the
                             pointer happened to be on the row --
                             and never visible at all on a touch
                             screen. Each of them is a CIRCLE
                             (a round control), so they read as
                             controls and not as loose glyphs. --}}
                        <div class="flex shrink-0 items-center gap-1">
                            {{-- Open the track's own page. A LINK
                                 (not a button): it carries the URL the
                                 server built from the LIVE track, so a
                                 renamed track or persona never hands
                                 out a stale address. It sits LEFT of
                                 the move-up chevron.

                                 The click goes through
                                 `openTrackFromQueue()` instead of a
                                 plain `wire:navigate`: the modal has to
                                 be CLOSED before the swap (an open
                                 `<dialog>` that the `@persist`ed player
                                 carries into the new page stops being
                                 modal, and the panel can then never be
                                 opened again). The method closes it,
                                 sets `showQueue` to false and then
                                 navigates in-app, so the music keeps
                                 playing. A modified click (new tab)
                                 is left to the browser. --}}
                            <a
                                href="{{ $item['url'] }}"
                                x-on:click="openTrackFromQueue($event)"
                                draggable="false"
                                class="flex h-7 w-7 items-center justify-center rounded-full border border-zinc-200 bg-white text-zinc-600 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700"
                                aria-label="{{ __('Open :title', ['title' => $item['title']]) }}"
                                title="{{ __('Open track') }}"
                                data-test="queue-panel-item-link"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                </svg>
                            </a>

                            <button
                                type="button"
                                wire:click="moveQueueItemUp({{ $item['queue_item_id'] ?? $item['id'] }})"
                                @disabled($index === 0)
                                class="flex h-7 w-7 items-center justify-center rounded-full border border-zinc-200 bg-white text-zinc-600 transition hover:bg-zinc-100 disabled:opacity-30 disabled:hover:bg-white dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:disabled:hover:bg-zinc-800"
                                aria-label="{{ __('Move up') }}"
                                title="{{ __('Move up') }}"
                                data-test="queue-panel-item-up"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 14l5-5 5 5z"/>
                                </svg>
                            </button>

                            <button
                                type="button"
                                wire:click="moveQueueItemDown({{ $item['queue_item_id'] ?? $item['id'] }})"
                                @disabled($index === count($queue) - 1)
                                class="flex h-7 w-7 items-center justify-center rounded-full border border-zinc-200 bg-white text-zinc-600 transition hover:bg-zinc-100 disabled:opacity-30 disabled:hover:bg-white dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:disabled:hover:bg-zinc-800"
                                aria-label="{{ __('Move down') }}"
                                title="{{ __('Move down') }}"
                                data-test="queue-panel-item-down"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 10l5 5 5-5z"/>
                                </svg>
                            </button>

                            <button
                                type="button"
                                wire:click="removeFromQueue({{ $item['queue_item_id'] ?? $item['id'] }})"
                                class="flex h-7 w-7 items-center justify-center rounded-full border border-rose-200 bg-white text-rose-600 transition hover:bg-rose-50 dark:border-rose-900/60 dark:bg-zinc-800 dark:text-rose-400 dark:hover:bg-rose-950/30"
                                aria-label="{{ __('Remove from queue') }}"
                                title="{{ __('Remove from queue') }}"
                                data-test="queue-panel-item-remove"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M19 13H5v-2h14v2z"/>
                                </svg>
                            </button>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    </flux:modal>
</div>
