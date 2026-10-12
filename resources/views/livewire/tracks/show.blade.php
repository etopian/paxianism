<div>
    <article
        x-data="{
            track: {
                id: @js($track->id),
                slug: @js($track->slug),
                title: @js($track->title),
                artist: @js($track->user->name),
                duration_ms: @js($track->duration_ms),
            },
            startGlobalPlayback() {
                window.dispatchEvent(new CustomEvent('track-selected', { detail: this.track }));
            },
        }"
        class="mx-auto max-w-5xl space-y-8 p-4"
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
          Track header — SoundCloud-inspired 2-column layout.

          Left column: Play button + title/meta + actions + waveform + composer.
          Right column: cover art (square).

          The header ends with the comment composer because SoundCloud
          does the same — the comment box is part of the track "view"
          rather than a separate "comments" section. The comment *list*
          lives in its own section below the header.

          Both Play buttons start playback: `data-test="header-play-button"`
          is the prominent entry-point on the cover/title row; the
          existing `data-test="play-button"` selector on the inline
          trackPagePlayer stays for the read-only waveform's own
          play/pause control (kept to preserve the existing test
          selectors).
        --}}
        <section class="grid grid-cols-1 items-start gap-6 md:grid-cols-[minmax(0,1fr)_280px]">
            {{-- LEFT column: header content --}}
            <div class="min-w-0 space-y-5">
                {{-- HEADER row: Play button + Title + meta --}}
                <header class="flex items-start gap-4">
                    <button
                        type="button"
                        @click="startGlobalPlayback"
                        class="mt-1 flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white shadow-md transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-500 focus-visible:ring-offset-2 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                        aria-label="{{ __('Play') }}"
                        data-test="header-play-button"
                    >
                        <svg class="ml-0.5 h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M8 5v14l11-7z"/>
                        </svg>
                    </button>

                    <div class="min-w-0 flex-1">
                        <h1 class="truncate text-2xl font-semibold leading-tight sm:text-3xl" title="{{ $track->title }}">{{ $track->title }}</h1>

                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            <a href="/u/{{ $track->user->username }}" class="font-medium text-zinc-900 underline dark:text-zinc-100" wire:navigate>{{ $track->user->name }}</a>
                            @if (! empty($track->tags))
                                ·
                                <a href="/tags/{{ $track->tags[0] }}" class="underline" wire:navigate>{{ $track->tags[0] }}</a>
                            @endif
                            · {{ $track->created_at->diffForHumans() }}
                        </p>

                        @if ($track->description)
                            <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $track->description }}</p>
                        @endif

                        @if (! empty($track->tags))
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($track->tags as $tag)
                                    <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">#{{ $tag }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </header>

                {{-- ACTION row: like / repost / follow / edit / delete --}}
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="toggleLike"
                        @disabled(auth()->id() === null)
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="like-button"
                    >
                        @php
                            $liked = $authId !== null && $track->likes()->where('user_id', $authId)->exists();
                        @endphp
                        <span class="text-rose-500">{{ $liked ? '♥' : '♡' }}</span>
                        <span>{{ $track->likes_count }}</span>
                    </button>

                    @if (! $isOwner)
                        <button
                            type="button"
                            wire:click="toggleRepost"
                            @disabled(auth()->id() === null)
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="repost-button"
                        >
                            @php
                                $reposted = $authId !== null && $track->reposts()->where('user_id', $authId)->exists();
                            @endphp
                            <flux:icon.arrow-path class="h-4 w-4 {{ $reposted ? 'text-emerald-500' : '' }}" />
                            <span>{{ $track->reposts_count }}</span>
                        </button>
                    @endif

                    @if (! $isOwner)
                        <button
                            type="button"
                            wire:click="toggleFollow"
                            @disabled(auth()->id() === null)
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="follow-button"
                        >
                            @php
                                $following = $authId !== null
                                    && $track->user->followers()->where('follower_id', $authId)->exists();
                            @endphp
                            <span>{{ $following ? __('Following') : __('Follow') }}</span>
                            <span class="text-zinc-500">·</span>
                            <span>{{ $track->user->followers_count }}</span>
                        </button>
                    @endif

                    @if ($isOwner)
                        <button
                            type="button"
                            wire:click="openEditModal"
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="edit-track-button"
                        >
                            {{ __('Edit') }}
                        </button>

                        <button
                            type="button"
                            wire:click="deleteTrack"
                            wire:confirm="{{ __('Delete this track? This cannot be undone.') }}"
                            class="inline-flex items-center gap-1.5 rounded-md border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950"
                            data-test="delete-track-button"
                        >
                            {{ __('Delete') }}
                        </button>
                    @endif
                </div>

                {{-- INLINE TRACK PAGE PLAYER: read-only waveform preview
                     with inline Play/Pause + Play-on-global + time.
                     The WaveSurfer instance is interactive — clicks
                     on the waveform seek — so the click-to-seek UX
                     is "free" without any extra wiring. --}}
                <section
                    x-data="trackPagePlayer({
                        track: {
                            id: @js($track->id),
                            slug: @js($track->slug),
                            title: @js($track->title),
                            artist: @js($track->user->name),
                            duration_ms: @js($track->duration_ms),
                        },
                        audioUrl: @js($audioUrl),
                        peaksUrl: @js($peaksUrl),
                        duration: @js(($track->duration_ms ?? 0) / 1000),
                    })"
                    class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                    data-test="track-page-player"
                >
                    {{-- The waveform plus the comment-marker overlay share
                         a single `position: relative` wrapper so the
                         markers' `position: absolute; left: <pct>%`
                         positions anchor to the waveform container's
                         width (not the document). The markers themselves
                         use `pointer-events: auto` so each one captures
                         its own click and dispatches `seek-track`,
                         while empty space on the overlay keeps
                         `pointer-events: none` and falls through to
                         WaveSurfer's click-to-seek. --}}
                    <div class="relative" data-test="track-page-waveform-container">
                        <div
                            x-ref="waveform"
                            class="h-20 w-full"
                            data-test="track-waveform-preview"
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
                              `seek-track` window event as the comment-row
                              timestamp pill, so both UX paths share one
                              listener (`global-player.js`,
                              `track-page-player.js`).

                              Sorted ascending by `timestamp_ms` so the
                              query's index-only path is used (see
                              `commentMarkers()` on the Livewire component
                              for the index story).
                            --}}
                            <div
                                class="pointer-events-none absolute inset-x-0 top-0 z-10 h-20"
                                data-test="comment-markers-overlay"
                            >
                                @foreach ($this->commentMarkers as $marker)
                                    <button
                                        type="button"
                                        onclick='window.dispatchEvent(new CustomEvent("seek-track", { detail: { trackId: {{ (int) $track->id }}, positionMs: {{ (int) $marker['timestamp_ms'] }} } }))'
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

                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            @click="togglePlay"
                            :disabled="! isReady"
                            :class="! isReady ? 'inline-flex cursor-not-allowed items-center gap-2 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white opacity-50 dark:bg-white dark:text-zinc-900' : 'inline-flex items-center gap-2 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200'"
                            :aria-label="isPlaying ? 'Pause' : 'Play'"
                            :aria-pressed="isPlaying ? 'true' : 'false'"
                            data-test="play-button"
                        >
                            <template x-if="! isReady">
                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-dasharray="32" stroke-dashoffset="16" stroke-linecap="round"/>
                                </svg>
                            </template>
                            <template x-if="isReady && ! isPlaying">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M8 5v14l11-7z"/>
                                </svg>
                            </template>
                            <template x-if="isReady && isPlaying">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                                </svg>
                            </template>
                            <span x-text="! isReady ? '{{ __('Loading…') }}' : (isPlaying ? '{{ __('Pause') }}' : '{{ __('Play') }}')"></span>
                        </button>

                        <button
                            type="button"
                            @click="startGlobalPlayback"
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="play-on-global-button"
                        >
                            {{ __('Play on global player') }}
                        </button>

                        <span
                            class="text-sm tabular-nums text-zinc-500 dark:text-zinc-400"
                            aria-live="polite"
                        >
                            <span x-text="formatTime(position)"></span>
                            <span> / </span>
                            <span x-text="formatTime(duration)"></span>
                        </span>

                        @if (! $track->isProcessed())
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800 dark:bg-amber-900 dark:text-amber-200">
                                {{ __('Processing…') }}
                            </span>
                        @endif
                    </div>
                </section>

                {{-- AUDIO STATUS banner --}}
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
                                {{ __('The audio file for this track is missing on disk. The track row exists but the underlying file was never stored — most often because the original upload was rejected by PHP') }}
                                (<code class="font-mono">upload_max_filesize</code>).
                                @if ($isOwner)
                                    {{ __('You can delete this track and re-upload.') }}
                                @endif
                            @else
                                {{ __('This track is still being processed in the background. If it doesn\u2019t finish in a few seconds, you can retry processing or delete the track and re-upload.') }}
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
                                        <span wire:loading.remove wire:target="retryProcessing">{{ __('Retry processing') }}</span>
                                        <span wire:loading wire:target="retryProcessing">{{ __('Retrying…') }}</span>
                                    </button>
                                @endif
                                <button
                                    type="button"
                                    wire:click="deleteTrack"
                                    wire:confirm="{{ __('Delete this track? This cannot be undone.') }}"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-rose-300 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-300 dark:hover:bg-rose-900"
                                    data-test="banner-delete-track-button"
                                >
                                    {{ __('Delete this track') }}
                                </button>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- COMMENT composer --}}
                <section class="space-y-4 pt-2">
                    <h2 class="text-lg font-medium">{{ __('Comments') }} <span class="text-zinc-500">·</span> <span class="text-zinc-500">{{ $track->comments_count }}</span></h2>

                    @auth
                        {{--
                          Comment composer (Phase 7 — timestamp capture).

                          Alpine-bound, not pure Livewire. The reason this
                          uses `@submit.prevent="submit()"` (Alpine) rather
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
                            1. Alpine `@submit.prevent="submit()"` fires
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
                            @submit.prevent="submit()"
                            x-data="commentComposer({ trackId: @js((int) $track->id), minHeight: 48, maxHeight: 200, maxChars: 2000 })"
                            class="overflow-hidden rounded-lg border border-zinc-200 focus-within:border-zinc-400 focus-within:ring-1 focus-within:ring-zinc-400 dark:border-zinc-700 dark:focus-within:border-zinc-500 dark:focus-within:ring-zinc-500"
                            data-test="comment-composer"
                        >
                            {{-- Auto-expanding textarea (Phase 7).
                                 The composer data factory exposes
                                 `expand()`, which sets
                                 `style.height = scrollHeight + 'px'`
                                 clamped between the minHeight /
                                 maxHeight values passed in above.
                                 minHeight matches the rows="2" baseline
                                 so an empty field never collapses;
                                 maxHeight (~7-8 lines) is the
                                 SoundCloud-style "scroll internally
                                 past this point" cap. The
                                 matching Tailwind utilities below keep
                                 the visual cap consistent if the
                                 inline style is ever cleared. --}}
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
                                            href="/u/{{ $this->replyTarget->user->username }}"
                                            class="font-medium text-rose-600 hover:underline dark:text-rose-400"
                                            wire:navigate
                                        >{{ '@' }}{{ $this->replyTarget->user->username }}</a>
                                    </span>
                                    <button
                                        type="button"
                                        wire:click="cancelReply"
                                        class="rounded px-1.5 py-0.5 font-medium text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-white"
                                        data-test="comment-reply-cancel"
                                    >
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
                                    @input="expand(); detectMention()"
                                    @keydown="onComposerKeydown($event)"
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
                                    @click.outside="_closeMention()"
                                    class="absolute left-2 right-2 top-full z-20 mt-1 max-h-60 overflow-y-auto rounded-md border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800"
                                    data-test="comment-mention-dropdown"
                                >
                                    <template x-for="(user, idx) in suggestedUsers" :key="user.id">
                                        <button
                                            type="button"
                                            @mousedown.prevent="selectMention(user)"
                                            @mouseenter="mentionActiveIndex = idx"
                                            :class="mentionActiveIndex === idx ? 'bg-zinc-100 dark:bg-zinc-700' : ''"
                                            class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm"
                                            data-test="comment-mention-option"
                                        >
                                            <template x-if="user.avatar_path">
                                                <img
                                                    :src="`/storage/${user.avatar_path}`"
                                                    :alt="user.name"
                                                    class="h-6 w-6 shrink-0 rounded-full object-cover"
                                                />
                                            </template>
                                            <template x-if="! user.avatar_path">
                                                <span
                                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-500 text-[10px] font-semibold text-white"
                                                    aria-hidden="true"
                                                ><span x-text="user.name.split(' ').map(p => p[0]).join('').slice(0, 2).toUpperCase()"></span></span>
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
                                            'text-amber-600 dark:text-amber-400': charCount >= Math.floor(maxChars * 0.9) && charCount < maxChars,
                                            'text-zinc-500 dark:text-zinc-400': charCount < Math.floor(maxChars * 0.9),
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
                    @endauth
                </section>
            </div>

            {{-- RIGHT column: cover art --}}
            <aside class="order-first md:order-last">
                @if ($track->cover_image_path)
                    <img
                        src="{{ \App\Support\StorageUrl::public($track->cover_image_path) }}"
                        alt="{{ $track->title }}"
                        class="aspect-square w-full rounded-lg object-cover shadow-md"
                        data-test="track-cover"
                    />
                @else
                    <div
                        class="flex aspect-square w-full items-center justify-center rounded-lg bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                        data-test="track-cover-placeholder"
                    >
                        <flux:icon.musical-note class="h-16 w-16" />
                    </div>
                @endif
            </aside>
        </section>

        {{-- COMMENTS LIST --}}
        <section class="space-y-4">
            <ul class="space-y-3" data-test="comments-list">
                @forelse ($this->comments as $comment)
                    <li class="flex gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700" data-test="comment-row">
                        <a
                            href="/u/{{ $comment->user->username }}"
                            wire:navigate
                            class="shrink-0"
                            aria-label="{{ __('View :name\'s profile', ['name' => $comment->user->name]) }}"
                            data-test="comment-avatar-link"
                        >
                            @if ($comment->user->avatar_path)
                                <img
                                    src="{{ \App\Support\StorageUrl::public($comment->user->avatar_path) }}"
                                    alt="{{ $comment->user->name }}"
                                    class="h-10 w-10 rounded-full object-cover"
                                    data-test="comment-avatar-image"
                                />
                            @else
                                <div
                                    class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-500 text-sm font-medium text-white"
                                    data-test="comment-avatar-initials"
                                >
                                    {{ $comment->user->initials() }}
                                </div>
                            @endif
                        </a>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                                <a href="/u/{{ $comment->user->username }}" class="font-medium underline" wire:navigate>{{ $comment->user->name }}</a>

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
                                        onclick='window.dispatchEvent(new CustomEvent("seek-track", { detail: { trackId: {{ (int) $track->id }}, positionMs: {{ (int) $comment->timestamp_ms }} } }))'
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
                                        class="rounded px-1.5 py-0.5 font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                        data-test="comment-reply"
                                    >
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
                                                href="/u/{{ $reply->user->username }}"
                                                wire:navigate
                                                class="shrink-0"
                                                aria-label="{{ __('View :name\'s profile', ['name' => $reply->user->name]) }}"
                                                data-test="comment-avatar-link"
                                            >
                                                @if ($reply->user->avatar_path)
                                                    <img
                                                        src="{{ \App\Support\StorageUrl::public($reply->user->avatar_path) }}"
                                                        alt="{{ $reply->user->name }}"
                                                        class="h-8 w-8 rounded-full object-cover"
                                                        data-test="comment-avatar-image"
                                                    />
                                                @else
                                                    <div
                                                        class="flex h-8 w-8 items-center justify-center rounded-full bg-rose-500 text-xs font-medium text-white"
                                                        data-test="comment-avatar-initials"
                                                    >
                                                        {{ $reply->user->initials() }}
                                                    </div>
                                                @endif
                                            </a>
                                            <div class="min-w-0 flex-1">
                                                <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                                                    <a href="/u/{{ $reply->user->username }}" class="font-medium underline" wire:navigate>{{ $reply->user->name }}</a>
                                                    <span class="text-zinc-500">· {{ $reply->created_at->diffForHumans() }}</span>
                                                </p>
                                                <p class="mt-1 break-words whitespace-pre-wrap text-sm text-zinc-800 dark:text-zinc-200" data-test="comment-body">{!! $reply->renderedBody() !!}</p>
                                                <div class="mt-1.5 flex items-center gap-3 text-xs">
                                                    @auth
                                                        <button
                                                            type="button"
                                                            wire:click="startReply({{ $reply->id }})"
                                                            class="rounded px-1.5 py-0.5 font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                                            data-test="comment-reply"
                                                        >
                                                            {{ __('Reply') }}
                                                        </button>
                                                    @endauth
                                                    @if ($authId === $reply->user_id || $authId === $track->user_id)
                                                        <button
                                                            type="button"
                                                            wire:click="deleteComment({{ $reply->id }})"
                                                            wire:confirm="{{ __('Delete this comment?') }}"
                                                            class="rounded px-1.5 py-0.5 font-medium text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-300"
                                                            aria-label="{{ __('Delete comment') }}"
                                                            data-test="comment-delete"
                                                        >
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
                        @if ($authId === $comment->user_id || $authId === $track->user_id)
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
                                class="self-start rounded px-1.5 py-0.5 text-xs font-medium text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-300"
                                aria-label="{{ __('Delete comment') }}"
                                data-test="comment-delete"
                            >
                                {{ __('Delete') }}
                            </button>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-zinc-500">{{ __('No comments yet.') }}</li>
                @endforelse
            </ul>
        </section>

        {{-- EDIT modal --}}
        @if ($isOwner)
            <flux:modal wire:model="showEditModal" focusable class="max-w-lg" data-test="edit-track-modal">
                <form wire:submit.prevent="saveEdit" class="space-y-4">
                    <div>
                        <flux:heading size="lg">{{ __('Edit track') }}</flux:heading>
                        <flux:subheading>{{ __('Update the title, description, tags, and cover image. The audio file cannot be changed.') }}</flux:subheading>
                    </div>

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
                        <flux:label>{{ __('Tags') }}</flux:label>
                        <flux:input wire:model="editTags" maxlength="255" placeholder="{{ __('Comma-separated, e.g. ambient, lofi, instrumental') }}" data-test="edit-tags" />
                        <flux:description>{{ __('Optional. Up to 255 characters.') }}</flux:description>
                        <flux:error name="editTags" />
                    </flux:field>

                    <flux:field>
                        <flux:checkbox wire:model="editIsPublic" :checked="$editIsPublic" data-test="edit-is-public" />
                        <flux:label>{{ __('Public') }}</flux:label>
                        <flux:description>{{ __('Anyone with the link can view public tracks.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Cover image') }}</flux:label>
                        @if ($track->cover_image_path)
                            <div class="mb-2 flex items-center gap-3" data-test="edit-current-cover">
                                <img
                                    src="{{ \App\Support\StorageUrl::public($track->cover_image_path) }}"
                                    alt="{{ $track->title }}"
                                    class="h-16 w-16 shrink-0 rounded object-cover"
                                />
                                <label class="inline-flex items-center gap-2 text-sm">
                                    <input type="checkbox" wire:model="editRemoveCover" class="rounded" data-test="edit-remove-cover" />
                                    <span>{{ __('Remove current cover') }}</span>
                                </label>
                            </div>
                        @endif
                        <flux:input
                            type="file"
                            wire:model="editCover"
                            accept="image/*"
                            data-test="edit-cover"
                        />
                        <flux:description>
                            {{ __('Optional. Replaces the current cover. Max size: :size.', ['size' => \App\Support\HumanFileSize::forHumans((int) config('media.cover.max_bytes'))]) }}
                        </flux:description>
                        <flux:error name="editCover" />
                    </flux:field>

                    <div class="flex justify-end gap-2">
                        <flux:button variant="filled" type="button" wire:click="closeEditModal" data-test="edit-cancel">
                            {{ __('Cancel') }}
                        </flux:button>
                        <flux:button variant="primary" type="submit" data-test="edit-save" wire:loading.attr="disabled" wire:target="saveEdit">
                            <span wire:loading.remove wire:target="saveEdit">{{ __('Save changes') }}</span>
                            <span wire:loading wire:target="saveEdit">{{ __('Saving…') }}</span>
                        </flux:button>
                    </div>
                </form>
            </flux:modal>
        @endif
    </article>
</div>
