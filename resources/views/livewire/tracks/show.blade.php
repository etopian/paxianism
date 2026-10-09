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
            startPlayback() {
                window.dispatchEvent(new CustomEvent('track-selected', { detail: this.track }));
            },
        }"
        class="mx-auto max-w-3xl space-y-6"
    >
        <header class="space-y-2">
            <div class="flex items-start gap-4">
                @if ($track->cover_image_path)
                    <img
                        src="{{ \App\Support\StorageUrl::public($track->cover_image_path) }}"
                        alt="{{ $track->title }}"
                        class="h-24 w-24 shrink-0 rounded-lg object-cover shadow"
                    />
                @else
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-lg bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                        <flux:icon.musical-note class="h-10 w-10" />
                    </div>
                @endif

                <div class="min-w-0 flex-1 space-y-1">
                    <h1 class="truncate text-2xl font-semibold">{{ $track->title }}</h1>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('Uploaded by') }}
                        <a href="/u/{{ $track->user->username }}" class="font-medium text-zinc-900 underline dark:text-zinc-100" wire:navigate>{{ $track->user->name }}</a>
                        · {{ $track->created_at->diffForHumans() }}
                    </p>
                    @if ($track->description)
                        <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $track->description }}</p>
                    @endif
                    @if (! empty($track->tags))
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($track->tags as $tag)
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">#{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2">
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
                        wire:click="deleteTrack"
                        wire:confirm="{{ __('Delete this track? This cannot be undone.') }}"
                        class="inline-flex items-center gap-1.5 rounded-md border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950"
                        data-test="delete-track-button"
                    >
                        {{ __('Delete') }}
                    </button>
                @endif
            </div>
        </header>

        <section
<section
            x-data="{
                peaksUrl: @js($peaksUrl),
                duration: @js(($track->duration_ms ?? 0) / 1000),
                waveformLoaded: false,
                wavesurfer: null,

                init() {
                    if (
                        this.waveformLoaded ||
                        !this.peaksUrl ||
                        !window.WaveSurfer ||
                        !this.$refs.preview
                    ) return;

                    // 1. Clean up any existing instance to prevent duplicates
                    if (this.wavesurfer) {
                        this.wavesurfer.destroy();
                    }

                    console.log('create');

                    this.waveformLoaded = true;

                    // Fetch peaks and render a non-interactive waveform preview.
                    fetch(this.peaksUrl, { headers: { Accept: 'application/json' } })
                        .then((r) => r.ok ? r.json() : null)
                        .then((payload) => {
                            if (!payload || !Array.isArray(payload.peaks)) {
                                this.waveformLoaded = false;
                                return;
                            }

                            this.wavesurfer = WaveSurfer.create({
                                container: this.$refs.preview,
                                peaks: [payload.peaks],
                                duration: this.duration,
                                height: 64,
                                waveColor: '#a1a1aa',
                                progressColor: '#e4e4e7',
                                cursorWidth: 0,
                                barWidth: 2,
                                barGap: 1,
                                barRadius: 1,
                                normalize: true,
                                interact: false,
                            });
                        })
                        .catch(() => {
                            this.waveformLoaded = false;
                            // Preview is non-critical.
                        });
                },
            }"
            class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
        >
            <div x-ref="preview" class="h-16 w-full" data-test="track-waveform-preview"></div>

            <div class="mt-3 flex items-center gap-3">
                <button
                    type="button"
                    @click="startPlayback"
                    class="inline-flex items-center gap-2 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                    data-test="play-button"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M8 5v14l11-7z"/>
                    </svg>
                    {{ __('Play on global player') }}
                </button>

                @if ($track->duration_ms)
                    <span class="text-sm tabular-nums text-zinc-500 dark:text-zinc-400">
                        {{ number_format($track->duration_ms / 1000, 2) }} {{ __('s') }}
                    </span>
                @endif

                @if (! $track->isProcessed())
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800 dark:bg-amber-900 dark:text-amber-200">
                        {{ __('Processing…') }}
                    </span>
                @endif
            </div>
        </section>

        @if ($audioIsMissing)
            <div
                class="rounded-md border border-rose-300 bg-rose-50 p-3 text-sm text-rose-900 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200"
                role="alert"
                data-test="audio-missing-banner"
            >
                <p class="font-medium">{{ __('Audio unavailable') }}</p>
                <p class="mt-1 text-xs">
                    {{ __('The audio file for this track is missing on disk. The track row exists but the underlying file was never stored — most often because the original upload was rejected by PHP') }}
                    (<code class="font-mono">upload_max_filesize</code>).
                    @if ($isOwner)
                        {{ __('You can delete this track and re-upload.') }}
                    @endif
                </p>
            </div>
        @endif

        <section class="space-y-4">
            <h2 class="text-lg font-medium">{{ __('Comments') }} <span class="text-zinc-500">·</span> <span class="text-zinc-500">{{ $track->comments_count }}</span></h2>

            @auth
                <form wire:submit="postComment" class="flex items-start gap-2">
                    <textarea
                        wire:model="newCommentBody"
                        rows="2"
                        maxlength="2000"
                        placeholder="{{ __('Add a comment…') }}"
                        class="flex-1 rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    ></textarea>
                    <button
                        type="submit"
                        class="self-end inline-flex items-center gap-2 rounded-md bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-50 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                        @disabled(trim($newCommentBody) === '')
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
                </form>
            @endauth

            <ul class="space-y-3">
                @forelse ($this->comments as $comment)
                    <li class="flex gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700" data-test="comment-row">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm">
                                <a href="/u/{{ $comment->user->username }}" class="font-medium underline" wire:navigate>{{ $comment->user->name }}</a>
                                <span class="text-zinc-500">· {{ $comment->created_at->diffForHumans() }}</span>
                            </p>
                            <p class="mt-1 whitespace-pre-wrap text-sm text-zinc-800 dark:text-zinc-200">{{ $comment->body }}</p>
                        </div>
                        @if ($authId === $comment->user_id || $authId === $track->user_id)
                            <button
                                type="button"
                                wire:click="deleteComment({{ $comment->id }})"
                                wire:confirm="{{ __('Delete this comment?') }}"
                                class="self-start text-xs text-zinc-500 hover:text-rose-600"
                                aria-label="{{ __('Delete comment') }}"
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
    </article>
</div>