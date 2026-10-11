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
        </header>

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
            <div
                x-ref="waveform"
                class="h-16 w-full"
                data-test="track-waveform-preview"
            ></div>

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

        @if ($audioIsMissing || $isStuckProcessing)
            {{--
              Unified "needs attention" banner for tracks that are
              broken in some way: the audio file is missing on
              disk, or processing is still pending.

              Before this banner existed, the only way to delete a
              broken track was a small button in the action bar
              that was easy to miss when the main issue was the
              broken state. Owners now have a prominent Delete
              button right next to the failure message, plus a
              Retry button when the audio exists and there's a
              chance re-running ProcessTrackAudio will succeed
              (e.g. the queue worker died between dispatch and
              pickup).
            --}}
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

        <section class="space-y-4">
            <h2 class="text-lg font-medium">{{ __('Comments') }} <span class="text-zinc-500">·</span> <span class="text-zinc-500">{{ $track->comments_count }}</span></h2>

            @auth
                {{--
                  Comment composer layout (Phase 5 polish).

                  The form used to be a single horizontal flex row —
                  `<textarea>` on the left, `<button>` on the right —
                  with both elements floating free in the comments
                  section. That looked loose and didn't read as one
                  unit. The new layout wraps both in a bordered
                  card: the textarea fills the top full-width and
                  the Post button sits in a footer row pinned to
                  the bottom-right corner, SoundCloud-style.

                  The three historical bug-fixes documented in the
                  previous revision are preserved:

                    1. `wire:model.live` so the server state is
                       in sync the moment the user stops typing
                       (without it, after the first successful
                       post the server-side `$newCommentBody` is
                       `''` and the action's no-op guard bails;
                       see `postComment()` in App\Livewire\Tracks\Show).
                    2. Alpine `x-bind:disabled` on the button so
                       its enabled/disabled state updates
                       instantly on every keystroke without
                       waiting for a server roundtrip.
                    3. `wire:submit.prevent` to make the
                       no-default-form-submission explicit; with
                       Livewire 4's reactive forms, this is
                       belt-and-braces.

                  `data-test="comment-submit"` is the canonical
                  selector for the Post button — keep it on the
                  `<button>` itself if you ever refactor this
                  markup again, the test suite is wired to it.
                --}}
                <form
                    wire:submit.prevent="postComment"
                    class="overflow-hidden rounded-lg border border-zinc-200 focus-within:border-zinc-400 focus-within:ring-1 focus-within:ring-zinc-400 dark:border-zinc-700 dark:focus-within:border-zinc-500 dark:focus-within:ring-zinc-500"
                    x-data="{ body: @entangle('newCommentBody') }"
                >
                    <textarea
                        wire:model.live.debounce.150ms="newCommentBody"
                        x-model="body"
                        rows="2"
                        maxlength="2000"
                        placeholder="{{ __('Add a comment…') }}"
                        class="block w-full resize-none border-0 bg-transparent px-3 py-3 text-sm leading-6 text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-0 dark:bg-transparent dark:text-zinc-100"
                    ></textarea>
                    <div class="flex items-center justify-end gap-2 border-t border-zinc-100 px-3 py-2 dark:border-zinc-700/60">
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
            @endauth

            <ul class="space-y-3">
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

    {{--
      Edit modal. Owner-only — the Edit button that opens it
      is already gated on $isOwner, and the Livewire methods
      double-check ownership as a defence-in-depth measure.
      Audio file is intentionally not editable here: replacing
      it would require re-processing and a different flow.
    --}}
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
</div>