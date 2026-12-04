<div class="mx-auto w-full max-w-[1240px] space-y-6">
    @php
        // The hero uses the OWNER's banner (the same banner the
        // profile page shows) as its background. The playlist has
        // no artwork of its own, so the first track's cover stands
        // in for it -- exactly like SoundCloud's playlist hero,
        // which shows the set's artwork on the left.
        $hasBanner = filled($playlist->banner_path);
        $artwork = $this->tracks->first();
        $durationLabel = $this->playlistDurationLabel();
        // An album is a release, a playlist is a curation. The
        // page is the same one -- only the wording and the
        // release date differ.
        $isAlbum = $playlist->isAlbum();
        $noun = $isAlbum ? __('album') : __('playlist');
    @endphp

    {{-- The hero.

         The CLIPPING (the `overflow-hidden` and the rounded
         corners) lives on the banner layer, not on the hero
         itself. The hero used to clip its own overflow, and the
         share drop-down -- which hangs below the toolbar -- was
         cut off at the hero's bottom edge (it looked like the
         menu was hiding behind the page).

         The banner layer is the only thing that needs the
         clipping: the image is `object-cover`, so it has to be
         clipped to the rounded corners. --}}
    <div
        class="@if ($hasBanner) playlist-banner-hero relative -mx-4 sm:mx-0 @endif"
        data-test="playlist-hero"
    >
        @if ($hasBanner)
            <div class="absolute inset-0 overflow-hidden sm:rounded-lg" aria-hidden="true">
                <img
                    src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->getTimestamp()) }}"
                    alt=""
                    aria-hidden="true"
                    class="h-full w-full object-cover"
                    data-test="playlist-banner"
                />
                <div
                    class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/25 to-transparent"
                ></div>
            </div>
        @endif

        <header
            class="@if ($hasBanner) relative flex flex-wrap items-end justify-between gap-4 px-5 pb-5 pt-28 text-white sm:px-6 sm:pb-6 sm:pt-40 @else flex flex-wrap items-start justify-between gap-4 @endif"
        >
            <div class="flex min-w-0 items-end gap-4">
                {{-- The artwork --}}
                <div
                    class="h-20 w-20 shrink-0 overflow-hidden rounded bg-zinc-200 shadow-lg sm:h-28 sm:w-28 @if ($hasBanner) ring-2 ring-white/70 @endif"
                    data-test="playlist-artwork"
                >
                    @if ($artwork !== null && $artwork->cover_image_path !== null)
                        <img
                            src="{{ \App\Support\StorageUrl::public($artwork->cover_image_path) }}"
                            alt="{{ $playlist->title }}"
                            class="h-full w-full object-cover"
                        >
                    @else
                        <span class="flex h-full w-full items-center justify-center text-zinc-400">
                            <flux:icon.musical-note class="h-8 w-8" />
                        </span>
                    @endif
                </div>

                <div class="min-w-0">
                    <h1
                        class="truncate text-2xl font-semibold @if ($hasBanner) drop-shadow sm:text-3xl @endif"
                        data-test="playlist-title"
                    >{{ $playlist->title }}</h1>

                    <p class="mt-1 text-sm @if ($hasBanner) text-white/90 @else text-zinc-500 dark:text-zinc-400 @endif">
                        {{ __('By') }}
                        <a
                            href="/u/{{ $playlist->user->username }}"
                            wire:navigate
                            class="font-medium @if ($hasBanner) text-white hover:underline @else underline @endif"
                        >{{ $playlist->user->name }}</a>
                        · <span data-test="playlist-track-count">{{ $playlist->tracks_count }} {{ __('tracks') }}</span>
                        @if ($durationLabel !== '')
                            · <span data-test="playlist-duration">{{ $durationLabel }}</span>
                        @endif
                        @if ($isAlbum && $playlist->release_date)
                            · <span data-test="album-release-date">{{ $playlist->release_date->format('Y') }}</span>
                        @endif
                        @if (! $playlist->is_public)
                            · <span class="text-amber-600 dark:text-amber-400">{{ __('Private') }}</span>
                        @endif
                    </p>

                    <p
                        class="mt-0.5 text-xs @if ($hasBanner) text-white/75 @else text-zinc-400 dark:text-zinc-500 @endif"
                        data-test="playlist-updated"
                    >
                        {{ __('Updated') }} {{ $playlist->updated_at?->diffForHumans() }}
                    </p>
                </div>
            </div>

            {{-- The action toolbar. Icon buttons, exactly like
                 SoundCloud's `soundActions` toolbar. --}}
            <div
                class="playlist-toolbar flex shrink-0 flex-wrap items-center gap-1"
                x-data="{ shareOpen: false, copied: false }"
                data-test="playlist-toolbar"
            >
                {{-- Share: a dropdown with the per-network targets
                     for the playlist itself. --}}
                <div class="relative">
                    <button
                        type="button"
                        x-on:click="shareOpen = ! shareOpen"
                        x-on:click.outside="shareOpen = false"
                        x-on:keydown.escape.window="shareOpen = false"
                        class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('Share :noun', ['noun' => $noun]) }}"
                        title="{{ __('Share') }}"
                        data-test="playlist-toolbar-share"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 .94l3.03 3.03-1.06 1.06-1.22-1.22V10h-1.5V3.81L6.03 5.03 4.97 3.97 8 .94z"/><path d="M3.25 6v6c0 .69.56 1.25 1.25 1.25h7c.69 0 1.25-.56 1.25-1.25V6h1.5v6a2.75 2.75 0 0 1-2.75 2.75h-7A2.75 2.75 0 0 1 1.75 12V6h1.5z"/></svg>
                    </button>

                    <div
                        x-show="shareOpen"
                        x-cloak
                        x-transition
                        class="absolute right-0 z-20 mt-1 w-44 rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                        data-test="playlist-toolbar-share-menu"
                    >
                        @foreach ($shareTargets as $target)
                            <a
                                href="{{ $target['url'] }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm text-zinc-700 transition hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                data-test="playlist-toolbar-share-{{ $target['key'] }}"
                            >
                                <x-share-icon :name="$target['key']" />
                                <span @class(['sr-only' => $target['key'] === 'x'])>{{ $target['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                {{-- Copy link --}}
                <button
                    type="button"
                    x-on:click="copyToClipboard(@js($this->pageUrl()), @js(__(':Noun link copied to the clipboard.', ['noun' => \Illuminate\Support\Str::ucfirst($noun)])))"
                    class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                    aria-label="{{ __('Copy link to :noun', ['noun' => $noun]) }}"
                    title="{{ __('Copy link') }}"
                    data-test="playlist-toolbar-copy-link"
                >
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 3.75A2.75 2.75 0 0 1 3.75 1h5.5a2.75 2.75 0 0 1 2.45 1.5H3.75c-.69 0-1.25.56-1.25 1.25v7.95A2.75 2.75 0 0 1 1 9.25v-5.5z"/><path d="M6.75 4A2.75 2.75 0 0 0 4 6.75v5.5A2.75 2.75 0 0 0 6.75 15h5.5A2.75 2.75 0 0 0 15 12.25v-5.5A2.75 2.75 0 0 0 12.25 4h-5.5zM5.5 6.75c0-.69.56-1.25 1.25-1.25h5.5c.69 0 1.25.56 1.25 1.25v5.5c0 .69-.56 1.25-1.25 1.25h-5.5c-.69 0-1.25-.56-1.25-1.25v-5.5z"/></svg>
                </button>

                {{-- Edit (owner only). Opens the edit modal --}}
                @if ($isOwner)
                    <button
                        type="button"
                        wire:click="openEditModal"
                        class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                        aria-label="{{ __('Edit :noun', ['noun' => $noun]) }}"
                        title="{{ __('Edit') }}"
                        data-test="playlist-toolbar-edit"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.013 1.427a1.75 1.75 0 0 1 2.474 0l1.086 1.086a1.75 1.75 0 0 1 0 2.474l-8.61 8.61c-.21.21-.47.364-.756.445l-3.251.93a.75.75 0 0 1-.927-.928l.929-3.25c.081-.286.235-.547.445-.758l8.61-8.611Zm.176 4.236L2.677 14.17l-.92.331.331-.92 8.51-8.51-.41-.408Z"/></svg>
                    </button>
                @endif

                {{-- "Add to play queue": every track of the playlist
                     joins the global player's queue, in the
                     playlist's order, at the END of the queue
                     (nothing that is already queued is thrown
                     away).

                     Client-side only: the button dispatches a
                     window event and the global player's Alpine
                     layer does the server call -- the same
                     pattern the track cards use for their "Add to
                     queue" button.

                     Guests can use it too: their queue lives in
                     the session, so it survives the navigation
                     just like a signed-in user's queue does. --}}
                @if (! $this->tracks->isEmpty())
                    <button
                        type="button"
                        x-data="{ added: false }"
                        @click="window.dispatchEvent(new CustomEvent('playlist-queued', { detail: { ids: @js($this->tracks->pluck('id')->all()) } })); added = true; setTimeout(() => { added = false }, 2500)"
                        class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-3 py-1.5 text-sm font-medium text-white shadow-sm transition hover:bg-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
                        data-test="playlist-add-to-player"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M3 10h11v2H3zm0-4h11v2H3zm0 8h7v2H3zm14-1.5l5 3-5 3z"/>
                        </svg>
                        <span x-text="added ? @js(__('Added to queue')) : @js(__('Add to play queue'))">{{ __('Add to play queue') }}</span>
                    </button>
                @endif

                {{-- Add track (owner only) --}}
                @if ($isOwner)
                    <flux:modal.trigger name="add-track">
                        <flux:button
                            variant="filled"
                            icon="plus"
                            size="sm"
                            data-test="playlist-add-track"
                        >{{ __('Add track') }}</flux:button>
                    </flux:modal.trigger>
                @endif

                {{-- Delete the playlist (owner only) --}}
                @if ($isOwner)
                    <button
                        type="button"
                        wire:click="deletePlaylist"
                        wire:confirm="{{ __('Delete this :noun? This cannot be undone.', ['noun' => $noun]) }}"
                        class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-rose-50 hover:text-rose-600 dark:text-zinc-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                        aria-label="{{ __('Delete :noun', ['noun' => $noun]) }}"
                        title="{{ __('Delete :noun', ['noun' => $noun]) }}"
                        data-test="playlist-toolbar-delete"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M5.75 11.25V7.25H7.25V11.25H5.75Z"/><path d="M8.75 7.25V11.25H10.25V7.25H8.75Z"/><path d="M11.2388 3.5H14.5V5H13.25V12.25C13.25 13.7688 12.0188 15 10.5 15H5.5C3.98122 15 2.75 13.7688 2.75 12.25V5H1.5V3.5H4.76121C4.88752 2.09837 6.06549 1 7.5 1H8.5C9.93451 1 11.1125 2.09838 11.2388 3.5ZM4.25 5V12.25C4.25 12.9404 4.80964 13.5 5.5 13.5H10.5C11.1904 13.5 11.75 12.9404 11.75 12.25V5H4.25Z"/></svg>
                    </button>
                @endif
            </div>
        </header>
    </div>

    {{-- The body: SoundCloud puts the owner's avatar in a narrow
         LEFT column and the track list in the wide RIGHT column.
         On small screens the left column collapses and the list
         takes the full width. --}}
    <div class="grid gap-8 md:grid-cols-[180px_minmax(0,1fr)]">
        <aside class="hidden md:block" data-test="playlist-owner">
            <a href="/u/{{ $playlist->user->username }}" wire:navigate class="block">
                @if ($playlist->user->avatar_path)
                    <img
                        src="{{ \App\Support\StorageUrl::public($playlist->user->avatar_path, $playlist->user->updated_at?->getTimestamp()) }}"
                        alt="{{ $playlist->user->name }}"
                        class="h-[120px] w-[120px] rounded-full object-cover"
                    >
                @else
                    <span class="flex h-[120px] w-[120px] items-center justify-center rounded-full bg-rose-500 text-2xl font-semibold text-white">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($playlist->user->name, 0, 1)) }}
                    </span>
                @endif
            </a>
            <a
                href="/u/{{ $playlist->user->username }}"
                wire:navigate
                class="mt-3 block truncate text-base font-semibold hover:underline"
                data-test="playlist-owner-name"
            >{{ $playlist->user->name }}</a>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $playlist->user->followers_count }} {{ __('followers') }}
            </p>
        </aside>

        <section class="min-w-0">
            @if ($playlist->description)
                <p class="mb-4 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300" data-test="playlist-description">
                    {{ $playlist->description }}
                </p>
            @endif

            @if ($this->tracks->isEmpty())
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="playlist-empty-state"
                >
                    @if ($isOwner)
                        {{ __('This :noun is empty. Click "Add track" to find public tracks.', ['noun' => $noun]) }}
                    @else
                        {{ __('This :noun is empty.', ['noun' => $noun]) }}
                    @endif
                </p>
            @else
                <ul class="border-t border-zinc-100 dark:border-zinc-800" data-test="playlist-tracks">
                    @foreach ($this->tracks as $index => $track)
                        <x-playlist-track-row
                            :track="$track"
                            :position="$index + 1"
                            :is-owner="$isOwner"
                            :liked="$this->likedTrackIds !== null && in_array($track->id, $this->likedTrackIds, true)"
                            :reposted="$this->repostedTrackIds !== null && in_array($track->id, $this->repostedTrackIds, true)"
                        />
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

@if ($isOwner)
    {{-- The "edit playlist" modal. SoundCloud opens a modal with
         three tabs (Basic info / Tracks / Metadata) instead of
         sending the owner to a separate page; this is the same
         shape.

         The "Tracks" tab holds a drag & drop list: the order lives
         in Alpine (`order`) while the user drags, and "Save
         changes" sends it to `saveTrackOrder()`, which rewrites
         the playlist's positions. --}}
    <flux:modal
        wire:model="showEditModal"
        name="edit-playlist"
        focusable
        class="max-w-2xl"
        data-test="edit-playlist-modal"
    >
        <div
            class="space-y-4"
            x-data="{
                tab: 'basic',
                order: @js($editOrder),
                tracks: @js($editTracks),
                dragging: null,
                dirty: false,
                drop(targetId) {
                    if (! this.dragging || this.dragging === targetId) {
                        this.dragging = null;
                        return;
                    }

                    const from = this.order.indexOf(this.dragging);
                    const to = this.order.indexOf(targetId);

                    if (from === -1 || to === -1) {
                        this.dragging = null;
                        return;
                    }

                    this.order.splice(from, 1);
                    this.order.splice(to, 0, this.dragging);
                    this.dragging = null;
                    this.dirty = true;
                },
                track(id) {
                    return this.tracks.find((t) => t.id === id) ?? null;
                },
                durationLabel(milliseconds) {
                    if (! milliseconds) return '';
                    const seconds = Math.floor(milliseconds / 1000);
                    const minutes = Math.floor(seconds / 60);
                    return minutes + ':' + String(seconds % 60).padStart(2, '0');
                },
                async remove(id) {
                    await $wire.removeTrack(id);
                    this.order = this.order.filter((trackId) => trackId !== id);
                    this.tracks = this.tracks.filter((t) => t.id !== id);
                    this.dirty = true;
                },
            }"
            x-on:playlist-order-saved.window="order = $event.detail.order; dirty = false"
        >
            <div>
                <flux:heading size="lg">{{ __('Edit :noun', ['noun' => $noun]) }}</flux:heading>
            </div>

            {{-- The tabs --}}
            <div
                class="flex gap-1 border-b border-zinc-200 dark:border-zinc-800"
                role="tablist"
                data-test="edit-playlist-tabs"
            >
                <button
                    type="button"
                    role="tab"
                    x-on:click="tab = 'basic'"
                    x-bind:aria-selected="tab === 'basic' ? 'true' : 'false'"
                    x-bind:class="tab === 'basic' ? 'border-rose-500 text-zinc-900 dark:text-zinc-100' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                    class="inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition"
                    data-test="edit-playlist-tab-basic"
                >
                    <flux:icon.information-circle class="h-4 w-4" />
                    {{ __('Basic info') }}
                </button>

                <button
                    type="button"
                    role="tab"
                    x-on:click="tab = 'tracks'"
                    x-bind:aria-selected="tab === 'tracks' ? 'true' : 'false'"
                    x-bind:class="tab === 'tracks' ? 'border-rose-500 text-zinc-900 dark:text-zinc-100' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                    class="inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition"
                    data-test="edit-playlist-tab-tracks"
                >
                    <flux:icon.musical-note class="h-4 w-4" />
                    {{ __('Tracks') }}
                </button>

                <button
                    type="button"
                    role="tab"
                    x-on:click="tab = 'metadata'"
                    x-bind:aria-selected="tab === 'metadata' ? 'true' : 'false'"
                    x-bind:class="tab === 'metadata' ? 'border-rose-500 text-zinc-900 dark:text-zinc-100' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                    class="inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition"
                    data-test="edit-playlist-tab-metadata"
                >
                    <flux:icon.tag class="h-4 w-4" />
                    {{ __('Metadata') }}
                </button>
            </div>

            {{-- TAB: BASIC INFO --}}
            <div x-show="tab === 'basic'" class="space-y-4" data-test="edit-playlist-panel-basic">
                <div class="space-y-1.5">
                    <label for="edit-playlist-title" class="text-sm font-medium">{{ __('Title') }}</label>
                    <input
                        id="edit-playlist-title"
                        type="text"
                        wire:model="editTitle"
                        maxlength="255"
                        placeholder="{{ __('Name your :noun', ['noun' => $noun]) }}"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="edit-playlist-title"
                    >
                    @error('editTitle')
                        <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="edit-playlist-description" class="text-sm font-medium">{{ __('Description') }}</label>
                    <textarea
                        id="edit-playlist-description"
                        rows="3"
                        wire:model="editDescription"
                        maxlength="5000"
                        placeholder="{{ __('Describe your :noun', ['noun' => $noun]) }}"
                        class="w-full resize-y rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="edit-playlist-description"
                    ></textarea>
                    @error('editDescription')
                        <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                @if ($isAlbum)
                    {{-- The release date. An album has one; a
                         playlist does not. --}}
                    <div class="space-y-1.5">
                        <label for="edit-album-release-date" class="text-sm font-medium">{{ __('Release date') }}</label>
                        <input
                            id="edit-album-release-date"
                            type="date"
                            wire:model="editReleaseDate"
                            class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                            data-test="edit-album-release-date"
                        >
                        @error('editReleaseDate')
                            <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                {{-- The banner. Same upload + crop flow as the
                     profile's banner field (the shared
                     `<x-image-cropper>` component): the user picks
                     a file, Cropt locks it to the 6:1 banner ratio,
                     and the cropped Blob is uploaded to the
                     `editBanner` Livewire property. --}}
                <div class="space-y-1.5">
                    <span class="text-sm font-medium">{{ __('Banner image') }}</span>

                    @if ($playlist->banner_path)
                        <div
                            class="flex items-center gap-3 rounded-md border border-zinc-200 p-2 dark:border-zinc-700"
                            data-test="edit-playlist-current-banner"
                        >
                            <img
                                src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->getTimestamp()) }}"
                                alt="{{ __('Current banner') }}"
                                class="h-12 w-full max-w-xs shrink-0 rounded object-cover"
                            >
                            <label class="inline-flex shrink-0 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    wire:model="removeBanner"
                                    class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                                    data-test="edit-playlist-remove-banner"
                                >
                                <span>{{ __('Remove current banner') }}</span>
                            </label>
                        </div>
                    @endif

                    <x-image-cropper
                        property="editBanner"
                        dataTest="playlist-edit-banner"
                        :viewportWidth="(int) config('media.banner.viewport_width')"
                        :viewportHeight="(int) config('media.banner.viewport_height')"
                        :boundaryWidth="(int) config('media.banner.boundary_width')"
                        :boundaryHeight="(int) config('media.banner.boundary_height')"
                        :outputSize="(int) config('media.banner.output_size')"
                        :outputQuality="(float) config('media.banner.output_quality') / 100"
                        :label="__('Banner image')"
                    />

                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('6:1 crop. JPEG or PNG, up to :size. The image is centered and resized to :w×:h on upload.', [
                            'size' => \App\Support\HumanFileSize::forHumans((int) config('media.banner.max_bytes')),
                            'w' => config('media.banner.output_width'),
                            'h' => config('media.banner.output_height'),
                        ]) }}
                    </p>

                    <flux:error name="editBanner" />
                </div>

                {{-- Privacy --}}
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">{{ __('Privacy') }}</legend>

                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            type="radio"
                            wire:model="editIsPublic"
                            value="1"
                            class="mt-0.5 border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                            data-test="edit-playlist-privacy-public"
                        >
                        <span class="text-sm">
                            <span class="font-medium">{{ __('Public') }}</span>
                            <span class="block text-zinc-500 dark:text-zinc-400">
                                {{ __('Anyone will be able to listen to this :noun.', ['noun' => $noun]) }}
                            </span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            type="radio"
                            wire:model="editIsPublic"
                            value="0"
                            class="mt-0.5 border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                            data-test="edit-playlist-privacy-private"
                        >
                        <span class="text-sm">
                            <span class="font-medium">{{ __('Private') }}</span>
                            <span class="block text-zinc-500 dark:text-zinc-400">
                                {{ __('Only you can see this :noun.', ['noun' => $noun]) }}
                            </span>
                        </span>
                    </label>
                </fieldset>
            </div>

            {{-- TAB: TRACKS (drag & drop) --}}
            <div x-show="tab === 'tracks'" class="space-y-3" x-cloak data-test="edit-playlist-panel-tracks">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Drag a track to reorder it.') }}
                </p>

                <ul
                    class="divide-y divide-zinc-100 rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
                    data-test="edit-playlist-track-list"
                >
                    <template x-for="(id, index) in order" :key="id">
                        <li
                            draggable="true"
                            x-on:dragstart="dragging = id"
                            x-on:dragend="dragging = null"
                            x-on:dragover.prevent
                            x-on:drop.prevent="drop(id)"
                            x-bind:class="dragging === id ? 'opacity-40' : ''"
                            class="flex cursor-grab items-center gap-3 bg-white px-3 py-2 active:cursor-grabbing dark:bg-zinc-900"
                            data-test="edit-playlist-track-item"
                        >
                            <span class="text-zinc-300 dark:text-zinc-600" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor"><path d="M2 4.5a.75.75 0 0 1 .75-.75h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 4.5Zm0 3.5a.75.75 0 0 1 .75-.75h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 8Zm.75 2.75a.75.75 0 0 0 0 1.5h10.5a.75.75 0 0 0 0-1.5H2.75Z"/></svg>
                            </span>

                            <span class="w-5 shrink-0 text-right text-xs tabular-nums text-zinc-400" x-text="index + 1"></span>

                            <template x-if="track(id)?.artwork">
                                <img
                                    x-bind:src="track(id).artwork"
                                    alt=""
                                    class="h-8 w-8 shrink-0 rounded object-cover"
                                >
                            </template>

                            <div class="min-w-0 flex-1 truncate text-sm">
                                <span class="font-medium" x-text="track(id)?.title"></span>
                                <span class="px-1 text-zinc-300 dark:text-zinc-600" aria-hidden="true">·</span>
                                <span class="text-zinc-500 dark:text-zinc-400" x-text="track(id)?.artist"></span>
                            </div>

                            <span
                                class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400"
                                x-text="durationLabel(track(id)?.duration)"
                            ></span>

                            <button
                                type="button"
                                x-on:click="remove(id)"
                                class="shrink-0 rounded p-1 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                                aria-label="{{ __('Remove track from :noun', ['noun' => $noun]) }}"
                                title="{{ __('Remove from :noun', ['noun' => $noun]) }}"
                                data-test="edit-playlist-track-remove"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6.94 8l-4.47 4.47 1.06 1.06L8 9.06l4.47 4.47 1.06-1.06L9.06 8l4.47-4.47-1.06-1.06L8 6.94 3.53 2.47 2.47 3.53 6.94 8z"/></svg>
                            </button>
                        </li>
                    </template>
                </ul>

                <div class="flex items-center justify-end gap-2">
                    <span
                        class="mr-auto text-xs text-zinc-500 dark:text-zinc-400"
                        x-show="dirty"
                        x-cloak
                        data-test="edit-playlist-order-dirty"
                    >{{ __('Unsaved changes') }}</span>

                    <button
                        type="button"
                        x-on:click="$wire.saveTrackOrder(order)"
                        x-bind:disabled="! dirty"
                        x-bind:class="dirty ? 'bg-rose-500 text-white hover:bg-rose-600' : 'cursor-not-allowed bg-zinc-200 text-zinc-400 dark:bg-zinc-800 dark:text-zinc-600'"
                        class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition"
                        data-test="edit-playlist-save-order"
                    >
                        <flux:icon.check class="h-4 w-4" />
                        {{ __('Save changes') }}
                    </button>
                </div>
            </div>

            {{-- TAB: METADATA --}}
            <div x-show="tab === 'metadata'" class="space-y-4" x-cloak data-test="edit-playlist-panel-metadata">
                <div class="space-y-1.5">
                    <label class="text-sm font-medium">{{ __('Permalink') }}</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="text"
                            readonly
                            value="{{ $this->pageUrl() }}"
                            onclick="this.select()"
                            class="min-w-0 flex-1 rounded-md border border-zinc-200 bg-zinc-50 px-3 py-2 font-mono text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            data-test="edit-playlist-permalink"
                        >
                        <button
                            type="button"
                            x-on:click="copyToClipboard($el.previousElementSibling.value, @js(__('Permalink copied to the clipboard.')))"
                            class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            data-test="edit-playlist-copy-permalink"
                        >
                            <flux:icon.clipboard class="h-3.5 w-3.5" />
                            {{ __('Copy') }}
                        </button>
                    </div>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('The permalink follows the owner and the playlist slug.') }}
                    </p>
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
                        <dd class="font-medium tabular-nums" data-test="edit-playlist-metadata-tracks">{{ $playlist->tracks_count }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Duration') }}</dt>
                        <dd class="font-medium tabular-nums" data-test="edit-playlist-metadata-duration">{{ $this->playlistDurationLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Created') }}</dt>
                        <dd class="font-medium">{{ $playlist->created_at?->diffForHumans() }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Updated') }}</dt>
                        <dd class="font-medium">{{ $playlist->updated_at?->diffForHumans() }}</dd>
                    </div>
                </dl>
            </div>

            {{-- The footer buttons --}}
            <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <button
                    type="button"
                    x-on:click="$wire.closeEditModal()"
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    data-test="edit-playlist-cancel"
                >
                    <flux:icon.x-mark class="h-4 w-4" />
                    {{ __('Cancel') }}
                </button>

                <button
                    type="button"
                    wire:click="saveEdit"
                    class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500"
                    data-test="edit-playlist-save"
                >
                    <flux:icon.check class="h-4 w-4" />
                    {{ __('Save changes') }}
                </button>
            </div>
        </div>
    </flux:modal>
@endif

@if ($isOwner)
    <flux:modal
        name="add-track"
        focusable
        class="relative max-w-lg"
        data-test="add-track-modal"
    >
        {{-- Close button stays in the top-right corner --}}
        <div class="absolute right-4 top-4 z-20">
            <flux:modal.close>
                <flux:button icon="x-mark"
                    variant="filled"
                    type="button"
                    size="sm"
                >
                    {{ __('Close') }}
                </flux:button>
            </flux:modal.close>
        </div>

        {{-- Keep modal content below the close button --}}
        <div class="space-y-4 pt-10">
            <div>
                <flux:heading size="lg">
                    {{ __('Add a track') }}
                </flux:heading>

                <flux:subheading>
                    {{ __('Search public tracks by title.') }}
                </flux:subheading>
            </div>

            <flux:input
                wire:model.live.debounce.300ms="trackSearch"
                :label="__('Search')"
                type="search"
                placeholder="{{ __('Type a track title') }}"
                autofocus
                data-test="add-track-search"
            />

            @if (trim($trackSearch) === '')
                <p class="rounded-md border border-dashed border-zinc-300 p-4 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    {{ __('Start typing to find tracks.') }}
                </p>
            @elseif ($this->trackResults->isEmpty())
                <p
                    class="rounded-md border border-dashed border-zinc-300 p-4 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="add-track-no-results"
                >
                    {{ __('No public tracks match that title.') }}
                </p>
            @else
                <ul
                    class="max-h-80 space-y-1 overflow-y-auto"
                    data-test="add-track-results"
                >
                    @foreach ($this->trackResults as $track)
                        <li class="flex items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <x-track-card-soundcloud
                                    :track="$track"
                                    :show-uploader="true"
                                />
                            </div>

                            <button
                                type="button"
                                wire:click="addTrack({{ $track->id }})"
                                class="inline-flex shrink-0 items-center gap-1 rounded-md bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                                data-test="add-track-result-add"
                            >
                                <flux:icon.plus class="h-3.5 w-3.5" />
                                {{ __('Add') }}
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </flux:modal>
@endif
</div>
