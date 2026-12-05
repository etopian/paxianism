{{--
    The playlist editor modal.

    ONE modal, two jobs: the owner edits an existing playlist or
    album on its own page, and creates a new one from the
    profile's "Playlists" / "Albums" tab. SoundCloud opens a modal
    with three tabs (Basic info / Tracks / Metadata) instead of
    sending the owner to a separate page -- this is that modal.

    The state lives on the PARENT Livewire component, and the
    property names are the same in both of them (that is what
    makes this component shareable):

        playlistTitle, playlistDescription, playlistIsPublic,
        playlistBanner, playlistReleaseDate, removeBanner

    The parent decides the flavour:
      - `existing` false  -> a NEW playlist: no current banner, no
        tracks yet, the permalink is a preview.
      - `existing` true   -> an existing playlist: the current
        banner, the track list, the real permalink.

    The "Tracks" tab is a slot: the edit modal fills it with the
    drag & drop list of the tracks that are already in the
    playlist, the create modal with the picker.
--}}
@props([
    'noun' => 'playlist',
    'heading' => 'Edit playlist',
    'isAlbum' => false,
    'existing' => true,
    'modalModel' => 'showEditModal',
    'modalName' => 'edit-playlist',
    'saveMethod' => 'saveEdit',
    'cancelMethod' => 'closeEditModal',
    'saveLabel' => 'Save changes',
    'permalink' => '',
    'permalinkNote' => null,
    'copyPermalink' => true,
    // A NEW playlist has no permalink yet: the preview is built
    // in the browser from the title, so it follows the typing
    // without a round trip to the server.
    'permalinkPreview' => false,
    'permalinkBase' => '',
    'editTracks' => [],
    'editOrder' => [],
    'currentBanner' => null,
    'bannerVersion' => null,
    'metadata' => [],
    // The `data-test` prefix. The edit modal uses
    // "edit-playlist", the profile's create modal
    // "profile-playlist" -- the same markup, two identities.
    'testPrefix' => 'edit-playlist',
])

<flux:modal
    wire:model="{{ $modalModel }}"
    name="{{ $modalName }}"
    focusable
    {{-- A FIXED WIDTH: the modal keeps the same width when the
         user switches between the tabs (so the layout does not
         jump around). The height follows the content. --}}
    class="w-[min(42rem,calc(100vw-3rem))] max-w-none"
    data-test="{{ $testPrefix }}-modal"
>
    <form wire:submit.prevent="{{ $saveMethod }}" class="space-y-4">
    {{-- The OUTER scope holds the open tab. It never changes, so
         a Livewire re-render (adding a track, saving the order)
         cannot throw the user back to the first tab. --}}
    <div class="space-y-4" x-data="{ tab: 'basic' }">
    {{-- The INNER scope holds the track list, which DOES change
         with every re-render. --}}
    <div
        class="space-y-4"
        x-data="{
            order: @js($editOrder),
            tracks: @js($editTracks),
            dragging: null,
            dirty: false,
            permalinkBase: @js($permalinkBase),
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
            slug(value) {
                return String(value ?? '')
                    .toLowerCase()
                    .trim()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/[\s-]+/g, '-')
                    .replace(/^-+|-+$/g, '') || 'playlist';
            },
            previewPermalink() {
                return this.permalinkBase + '/' + this.slug(this.$wire.playlistTitle);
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
        {{-- A track added through the picker in this tab. The list
             is an Alpine list, so the server tells the scope about
             the new track. The check keeps it idempotent: a
             re-render may have re-seeded the list from the server
             already (the track is in the playlist by then). --}}
        x-on:playlist-track-added.window="
            const added = $event.detail.track;
            if (! this.order.includes(added.id)) {
                this.order.push(added.id);
                this.tracks.push(added);
            }
        "
    >
        <div class="flex shrink-0 items-center gap-3">
            {{-- The COVER of the album / playlist. It is the
                 banner (the same image the hero shows), so the
                 editor shows what the page will look like -- and
                 the "Remove current banner" box right below it
                 works on the very same image. --}}
            @if ($existing && $currentBanner)
                <img
                    src="{{ \App\Support\StorageUrl::public($currentBanner, $bannerVersion) }}"
                    alt="{{ __('The current cover') }}"
                    class="h-16 w-16 shrink-0 rounded-md object-cover"
                    data-test="{{ $testPrefix }}-cover"
                />
            @else
                <span
                    class="flex h-16 w-16 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-400 dark:bg-zinc-800 dark:text-zinc-600"
                    data-test="{{ $testPrefix }}-cover-placeholder"
                >
                    <flux:icon.photo class="h-6 w-6" />
                </span>
            @endif

            <flux:heading size="lg" data-test="{{ $testPrefix }}-modal-heading">{{ $heading }}</flux:heading>
        </div>

        {{-- The tabs --}}
        <div
            class="flex shrink-0 gap-1 border-b border-zinc-200 dark:border-zinc-800"
            role="tablist"
            data-test="{{ $testPrefix }}-tabs"
        >
            <button
                type="button"
                role="tab"
                x-on:click="tab = 'basic'"
                x-bind:aria-selected="tab === 'basic' ? 'true' : 'false'"
                x-bind:class="tab === 'basic' ? 'border-rose-500 text-zinc-900 dark:text-zinc-100' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                class="inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition"
                data-test="{{ $testPrefix }}-tab-basic"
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
                data-test="{{ $testPrefix }}-tab-tracks"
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
                data-test="{{ $testPrefix }}-tab-metadata"
            >
                <flux:icon.tag class="h-4 w-4" />
                {{ __('Metadata') }}
            </button>
        </div>

        {{-- The panels. --}}
        <div data-test="{{ $testPrefix }}-panels">

        {{-- TAB: BASIC INFO --}}
        <div x-show="tab === 'basic'" class="space-y-4" data-test="{{ $testPrefix }}-panel-basic">
            <div class="space-y-1.5">
                <label for="edit-playlist-title" class="text-sm font-medium">{{ __('Title') }}</label>
                <input
                    id="edit-playlist-title"
                    type="text"
                    wire:model="playlistTitle"
                    required
                    maxlength="255"
                    placeholder="{{ __('Name your :noun', ['noun' => $noun]) }}"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                    data-test="{{ $testPrefix }}-title"
                >
                @error('playlistTitle')
                    <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label for="edit-playlist-description" class="text-sm font-medium">{{ __('Description') }}</label>
                <textarea
                    id="edit-playlist-description"
                    rows="3"
                    wire:model="playlistDescription"
                    maxlength="5000"
                    placeholder="{{ __('Describe your :noun', ['noun' => $noun]) }}"
                    class="w-full resize-y rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                    data-test="{{ $testPrefix }}-description"
                ></textarea>
                @error('playlistDescription')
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
                        wire:model="playlistReleaseDate"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="{{ $testPrefix }}-release-date"
                    >
                    @error('playlistReleaseDate')
                        <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            {{-- The banner. Same upload + crop flow as the
                 profile's banner field (the shared
                 `<x-image-cropper>` component): the user picks
                 a file, Cropt locks it to the 6:1 banner ratio,
                 and the cropped Blob is uploaded to the
                 `playlistBanner` Livewire property. --}}
            <div class="space-y-1.5">
                <span class="text-sm font-medium">{{ __('Banner image') }}</span>

                @if ($existing && $currentBanner)
                    <div
                        class="flex items-center gap-3 rounded-md border border-zinc-200 p-2 dark:border-zinc-700"
                        data-test="{{ $testPrefix }}-current-banner"
                    >
                        <img
                            src="{{ \App\Support\StorageUrl::public($currentBanner, $bannerVersion) }}"
                            alt="{{ __('Current banner') }}"
                            class="h-12 w-full max-w-xs shrink-0 rounded object-cover"
                        >
                        <label class="inline-flex shrink-0 items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                wire:model="removeBanner"
                                class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                                data-test="{{ $testPrefix }}-remove-banner"
                            >
                            <span>{{ __('Remove current banner') }}</span>
                        </label>
                    </div>
                @endif

                <x-image-cropper
                    property="playlistBanner"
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

                <flux:error name="playlistBanner" />
            </div>

            {{-- Privacy --}}
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">{{ __('Privacy') }}</legend>

                <label class="flex cursor-pointer items-start gap-2">
                    <input
                        type="radio"
                        wire:model="playlistIsPublic"
                        value="1"
                        class="mt-0.5 border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                        data-test="{{ $testPrefix }}-privacy-public"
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
                        wire:model="playlistIsPublic"
                        value="0"
                        class="mt-0.5 border-zinc-300 text-rose-500 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                        data-test="{{ $testPrefix }}-privacy-private"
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

        {{-- TAB: TRACKS. The content differs: an existing playlist
             shows the drag & drop list of the tracks it holds, a
             new one shows the picker. --}}
        <div x-show="tab === 'tracks'" class="space-y-3" x-cloak data-test="{{ $testPrefix }}-panel-tracks">
            {{ $tracks }}
        </div>

        {{-- TAB: METADATA --}}
        <div x-show="tab === 'metadata'" class="space-y-4" x-cloak data-test="{{ $testPrefix }}-panel-metadata">
            <div class="space-y-1.5">
                <label class="text-sm font-medium">{{ __('Permalink') }}</label>
                <div class="flex items-center gap-2">
                    <input
                        type="text"
                        readonly
                        @if ($permalinkPreview)
                            x-bind:value="previewPermalink()"
                        @else
                            value="{{ $permalink }}"
                        @endif
                        onclick="this.select()"
                        class="min-w-0 flex-1 rounded-md border border-zinc-200 bg-zinc-50 px-3 py-2 font-mono text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        data-test="{{ $testPrefix }}-permalink"
                    >
                    @if ($copyPermalink)
                        <button
                            type="button"
                            x-on:click="copyToClipboard($el.previousElementSibling.value, @js(__('Permalink copied to the clipboard.')))"
                            class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            data-test="{{ $testPrefix }}-copy-permalink"
                        >
                            <flux:icon.clipboard class="h-3.5 w-3.5" />
                            {{ __('Copy') }}
                        </button>
                    @endif
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $permalinkNote ?? __('The permalink follows the owner and the playlist slug.') }}
                </p>
            </div>

            @if ($metadata !== [])
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    @foreach ($metadata as $item)
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ $item['label'] }}</dt>
                            <dd class="font-medium tabular-nums" data-test="{{ $testPrefix }}-metadata-{{ $item['key'] }}">{{ $item['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>

        </div>

        {{-- The footer buttons --}}
        <div class="flex shrink-0 justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
            <button
                type="button"
                x-on:click="$wire.{{ $cancelMethod }}()"
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                data-test="{{ $testPrefix }}-cancel"
            >
                <flux:icon.x-mark class="h-4 w-4" />
                {{ __('Cancel') }}
            </button>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="{{ $saveMethod }}"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500"
                data-test="{{ $testPrefix }}-save"
            >
                <flux:icon.check class="h-4 w-4" />
                <span wire:loading.remove wire:target="{{ $saveMethod }}">{{ $saveLabel }}</span>
                <span wire:loading wire:target="{{ $saveMethod }}">{{ __('Saving…') }}</span>
            </button>
        </div>
    </div>
    </div>
    </form>
</flux:modal>
