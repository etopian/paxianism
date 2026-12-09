{{--
    The upload form, modelled on SoundCloud's.

    Layout:

      +------------------------------+--------------------------------+
      |  the artwork picker          |  title, track link, artists,   |
      |  (a big square)              |  genre, tags, description,     |
      |                              |  visibility                   |
      +------------------------------+--------------------------------+
      |  the audio file              |
      +------------------------------+--------------------------------+
      |  Options (the permission switches)                            |
      +------------------------------+--------------------------------+
      |  Advanced details (accordion)                                 |
      +------------------------------+--------------------------------+
      |  Audio clip (accordion)                                        |
      +------------------------------+--------------------------------+
      |  Licensing (accordion)                                         |
      +------------------------------+--------------------------------+

    Every `data-test` marker below is part of the contract the
    tests assert on.
--}}
<div>
    <div class="mx-auto w-full max-w-[1240px]">
        <flux:heading size="xl">{{ __('Upload a track') }}</flux:heading>
        <flux:subheading>{{ __('Audio file plus optional cover image. Files are processed in the background; you will be taken to your track page immediately.') }}</flux:subheading>

        <form
            wire:submit="save"
            class="mt-6 mb-20 space-y-6"
            data-test="upload-form"
            x-data="trackUploadForm({ initialCover: @js($cover ? $cover->temporaryUrl() : null) })"
        >
            {{-- ------------------------------------------------------------------
                 The artwork + the main fields
            ------------------------------------------------------------------ --}}
            <div class="grid gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
                {{-- The artwork picker --}}
                <div>
                    <label
                        for="upload-cover"
                        class="group relative flex aspect-square w-full cursor-pointer flex-col items-center justify-center gap-3 overflow-hidden rounded-xl border-2 border-dashed border-zinc-300 bg-zinc-50 text-center transition hover:border-rose-400 hover:bg-rose-50/40 focus-within:border-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-rose-500 dark:hover:bg-rose-950/30"
                        data-test="upload-artwork"
                    >
                        {{-- The placeholder. It sits UNDER the
                             cover images, so it needs no state of
                             its own: the image covers it. --}}
                        <div class="flex flex-col items-center gap-3 px-4 text-zinc-500 dark:text-zinc-400">
                            <flux:icon.photo class="h-10 w-10" />
                            <span class="text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ __('Add new artwork') }}</span>
                            <span class="text-xs">{{ __('JPEG, PNG or GIF.') }}</span>
                        </div>

                        {{-- The cover the BROWSER holds: the file the
                             artist just picked (a local object URL),
                             shown before it has travelled to the
                             server. --}}
                        <img
                            x-show="coverPreview"
                            x-cloak
                            :src="coverPreview || ''"
                            alt=""
                            class="absolute inset-0 h-full w-full object-cover"
                            data-test="upload-artwork-preview"
                        />

                        {{-- The cover the SERVER holds: the file the
                             artist uploaded, or the artwork EMBEDDED
                             in the audio file (the server extracts
                             it -- see `App\Support\AudioMetadata`).
                             It shows while no local preview is in
                             front of it. The element only exists
                             when there IS a server cover, so it can
                             never show an empty image. --}}
                        @if ($cover)
                            <img
                                x-show="! coverPreview"
                                x-cloak
                                src="{{ $cover->temporaryUrl() }}"
                                alt=""
                                class="absolute inset-0 h-full w-full object-cover"
                                data-test="upload-artwork-server-preview"
                            />
                        @endif

                        {{-- The UPLOAD PROGRESS, at the image itself:
                             the cover is on its way to the server,
                             and the artist watches it travel. --}}
                        <div
                            x-show="coverUploading"
                            x-cloak
                            class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-zinc-950/70"
                            data-test="upload-cover-progress"
                        >
                            <svg class="h-6 w-6 animate-spin text-white" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" stroke="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                            <span class="text-xs font-medium tabular-nums text-white" x-text="coverProgress + '%'">0%</span>
                        </div>

                        {{-- The overlay that appears on hover --}}
                        <span class="absolute inset-0 flex items-center justify-center bg-zinc-950/50 text-sm font-medium text-white opacity-0 transition group-hover:opacity-100">
                            {{ __('Change artwork') }}
                        </span>
                    </label>

                    <input
                        id="upload-cover"
                        type="file"
                        accept="image/jpeg,image/png,image/gif"
                        class="sr-only"
                        data-test="upload-cover-input"
                        x-on:change="pickCover($event)"
                    />

                    <flux:error name="cover" />
                    <flux:description>
                        {{ __('Max') }} {{ \App\Support\HumanFileSize::forHumans((int) config('media.cover.max_bytes')) }}.
                    </flux:description>
                </div>

                {{-- The main fields --}}
                <div class="space-y-5">
                    <flux:field>
                        <flux:label>{{ __('Audio file') }} <span class="text-rose-500">*</span></flux:label>
                        <input
                            type="file"
                            accept="audio/mpeg,audio/mp4,audio/ogg,audio/wav,audio/x-wav,audio/webm,audio/flac"
                            class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                            data-test="upload-audio-input"
                            x-on:change="pickAudio($event)"
                        />
                        {{-- The UPLOAD PROGRESS, at the field: the
                             audio file is big, and the artist watches
                             it travel instead of staring at a
                             frozen page. --}}
                        <div
                            x-show="audioUploading"
                            x-cloak
                            class="mt-2"
                            data-test="upload-audio-progress"
                        >
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                <div
                                    class="h-full rounded-full bg-rose-500 transition-[width] duration-200"
                                    x-bind:style="'width: ' + audioProgress + '%'"
                                ></div>
                            </div>
                            <p class="mt-1 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                                <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" stroke="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                                <span x-text="'{{ __('Uploading the audio file…') }} ' + audioProgress + '%'">{{ __('Uploading the audio file…') }} 0%</span>
                            </p>
                        </div>
                        <flux:error name="audio" />
                        <flux:description>
                            {{ __('Max') }} {{ \App\Support\HumanFileSize::forHumans((int) config('media.audio.max_bytes')) }}.
                            {{ __('Accepted formats') }}: mp3, m4a, ogg, wav, webm, flac.
                            @if ((int) ini_get('upload_max_filesize') < ((int) config('media.audio.max_bytes') / 1024 / 1024))
                                <span class="mt-1 block rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200" data-test="php-ini-warning">
                                    {{ __('PHP') }} <code class="font-mono">upload_max_filesize</code> = {{ ini_get('upload_max_filesize') }}.
                                    {{ __('Bump it (and') }} <code class="font-mono">post_max_size</code>{{ __(') in php.ini to allow larger audio files.') }}
                                </span>
                            @endif
                        </flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Track title') }} <span class="text-rose-500">*</span></flux:label>
                        <flux:input
                            wire:model.live.debounce.300ms="title"
                            required
                            maxlength="255"
                            placeholder="{{ __('What is the name of your track?') }}"
                            data-test="upload-title"
                        />
                        <flux:error name="title" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Track link') }}</flux:label>
                        <flux:input
                            wire:model.live.debounce.300ms="slug"
                            maxlength="120"
                            placeholder="{{ __('your-track') }}"
                            data-test="upload-slug"
                        />
                        <flux:error name="slug" />
                        <flux:description>
                            <span class="break-all" data-test="upload-permalink">
                                {{ rtrim(config('app.url'), '/') }}/p/{{ \App\Support\ActingPersona::current()?->slug }}/{{ $slug !== '' ? $slug : __('your-track') }}
                            </span>
                        </flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Main Artist(s)') }}</flux:label>
                        <flux:input
                            wire:model="artists"
                            maxlength="255"
                            placeholder="{{ __('Your artist name') }}"
                            data-test="upload-artists"
                        />
                        <flux:error name="artists" />
                        <flux:description>{{ __('Tip: Use commas to add multiple artist names. Leave it empty to use your profile name.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Genre') }}</flux:label>
                        <flux:select wire:model="genreId" data-test="upload-genre">
                            <option value="0">{{ __('No genre') }}</option>
                            @foreach ($genres as $genre)
                                <option value="{{ $genre->id }}">{{ $genre->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:error name="genreId" />
                        <flux:description>{{ __('Genre sets the main category for your track. Tags are mood, style, and keywords that help listeners discover it. They\'re not the same thing.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Tags') }}</flux:label>
                        <flux:input
                            wire:model="tags"
                            maxlength="255"
                            placeholder="{{ __('Add styles, moods, tempo.') }}"
                            data-test="upload-tags"
                        />
                        <flux:error name="tags" />
                        <flux:description>{{ __('Comma-separated. Duplicates and whitespace are stripped.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Description') }}</flux:label>
                        <flux:textarea
                            wire:model="description"
                            rows="4"
                            maxlength="5000"
                            placeholder="{{ __('Tracks with descriptions tend to get more plays and engagements.') }}"
                            data-test="upload-description"
                        />
                        <flux:error name="description" />
                    </flux:field>

                    {{-- The lyrics are typed in the lyrics MODAL (the
                         same one the track page uses to show them).
                         The button dispatches a window event; the
                         modal's Alpine listener opens it in compose
                         mode, and the text comes back through the
                         Livewire event `lyrics-composed`. --}}
                    <flux:field>
                        <flux:label>{{ __('Lyrics') }}</flux:label>
                        <div class="flex flex-wrap items-center gap-3">
                            <flux:button
                                type="button"
                                variant="filled"
                                x-on:click="$dispatch('show-track-lyrics-compose', { lyrics: @js($lyrics) })"
                                data-test="upload-lyrics-open"
                            >
                                <flux:icon.document-text class="h-4 w-4" />
                                <span>{{ $lyrics !== '' ? __('Edit lyrics') : __('Add lyrics') }}</span>
                            </flux:button>

                            @if ($lyrics !== '')
                                <span
                                    class="text-xs text-zinc-500 dark:text-zinc-400"
                                    data-test="upload-lyrics-summary"
                                >
                                    {{ __(':count characters pasted', ['count' => mb_strlen($lyrics)]) }}
                                </span>
                            @endif
                        </div>
                        <flux:error name="lyrics" />
                        <flux:description>{{ __('Optional. The lyrics are shown to everyone on the track page.') }}</flux:description>
                    </flux:field>

                    {{-- The visibility --}}
                    <flux:field>
                        <flux:label>{{ __('Visibility') }}</flux:label>
                        <flux:select wire:model.live="visibility" data-test="upload-visibility">
                            <option value="public">{{ __('Public') }}</option>
                            <option value="private">{{ __('Private') }}</option>
                            <option value="scheduled">{{ __('Scheduled') }}</option>
                        </flux:select>
                        <flux:error name="visibility" />
                        <flux:description data-test="upload-visibility-description">
                            @switch($visibility)
                                @case('private')
                                    {{ __('Only you can listen to this track.') }}
                                    @break
                                @case('scheduled')
                                    {{ __('The track stays private until the release time arrives.') }}
                                    @break
                                @default
                                    {{ __('Anyone can access and listen to this track.') }}
                            @endswitch
                        </flux:description>
                    </flux:field>

                    @if ($visibility === 'scheduled')
                        <flux:field>
                            <flux:label>{{ __('Release date and time') }} <span class="text-rose-500">*</span></flux:label>
                            <flux:input
                                type="datetime-local"
                                wire:model="scheduledReleaseAt"
                                data-test="upload-scheduled-release-at"
                            />
                            <flux:error name="scheduledReleaseAt" />
                            <flux:description>{{ __('The track is made public at this date and time.') }}</flux:description>
                        </flux:field>
                    @endif
                </div>
            </div>

            {{-- ------------------------------------------------------------------
                 Options (the permission switches)
            ------------------------------------------------------------------ --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Options') }}</flux:heading>

                <div class="grid gap-x-8 gap-y-5 md:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-downloadable">
                        <flux:checkbox wire:model="isDownloadable" :checked="$isDownloadable" class="mt-0.5" data-test="upload-downloadable" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Enable direct downloads') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Allow listeners to download the original audio file.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-offline">
                        <flux:checkbox wire:model="offlineListening" :checked="$offlineListening" class="mt-0.5" data-test="upload-offline-listening" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Offline listening') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Offline listening allows this track to be played on devices without an internet connection.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-feedable">
                        <flux:checkbox wire:model="feedable" :checked="$feedable" class="mt-0.5" data-test="upload-feedable" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Include in RSS feed') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Choose whether you want this track to show up in the “Feed” tab for easy discoverability.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-embeddable">
                        <flux:checkbox wire:model="embeddable" :checked="$embeddable" class="mt-0.5" data-test="upload-embeddable" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Display embed code') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Choose whether you want this track’s embedded-player code to be displayed publicly.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-api-streamable">
                        <flux:checkbox wire:model="apiStreamable" :checked="$apiStreamable" class="mt-0.5" data-test="upload-api-streamable" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Enable app playback') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Choose whether you want this track to be playable outside of the site and its apps.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-commentable">
                        <flux:checkbox wire:model="commentable" :checked="$commentable" class="mt-0.5" data-test="upload-commentable" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Allow people to comment on your track') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Turn this off to close the comments on the track.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-reveal-comments">
                        <flux:checkbox wire:model="revealComments" :checked="$revealComments" class="mt-0.5" data-test="upload-reveal-comments" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Show track comments to public') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('The comments are only visible to you until this is on.') }}</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3" wire:key="option-reveal-stats">
                        <flux:checkbox wire:model="revealStats" :checked="$revealStats" class="mt-0.5" data-test="upload-reveal-stats" />
                        <span>
                            <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('Show track insights to public') }}</span>
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('The play, like and repost counts are only visible to you until this is on.') }}</span>
                        </span>
                    </label>
                </div>
            </flux:card>

            {{-- ------------------------------------------------------------------
                 Advanced details
            ------------------------------------------------------------------ --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Advanced details') }}</flux:heading>
                <flux:subheading>{{ __('Buy link, record label, release date, publisher...') }}</flux:subheading>

                <div class="grid gap-5 md:grid-cols-2">
                    <flux:field>
                        <flux:label>{{ __('Buy link') }}</flux:label>
                        <flux:input
                            wire:model="purchaseUrl"
                            type="url"
                            maxlength="2048"
                            placeholder="{{ __('Add a link to let your fans purchase the track from another site.') }}"
                            data-test="upload-purchase-url"
                        />
                        <flux:error name="purchaseUrl" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Record label') }}</flux:label>
                        <flux:input
                            wire:model="labelName"
                            maxlength="255"
                            placeholder="{{ __('If your track is released under a specific record label, you can add that here.') }}"
                            data-test="upload-label-name"
                        />
                        <flux:error name="labelName" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Release title') }}</flux:label>
                        <flux:input
                            wire:model="releaseTitle"
                            maxlength="255"
                            placeholder="{{ __('If your track is part of an album, EP, or project, you can add that here.') }}"
                            data-test="upload-release-title"
                        />
                        <flux:error name="releaseTitle" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Release date') }}</flux:label>
                        <flux:input
                            wire:model="releaseDate"
                            type="date"
                            data-test="upload-release-date"
                        />
                        <flux:error name="releaseDate" />
                        <flux:description>{{ __('If your track has a specific release date, you can add that here.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Publisher') }}</flux:label>
                        <flux:input wire:model="publisher" maxlength="255" data-test="upload-publisher" />
                        <flux:error name="publisher" />
                        <flux:description>{{ __('A music publisher helps songwriters promote and monetize their songs and make sure they are compensated when their songs are used.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Composer') }}</flux:label>
                        <flux:input wire:model="composer" maxlength="255" data-test="upload-composer" />
                        <flux:error name="composer" />
                        <flux:description>{{ __('The person or group responsible for writing the underlying music of the track.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('ISRC') }}</flux:label>
                        <flux:input
                            wire:model="isrc"
                            maxlength="20"
                            placeholder="ABCDE12345"
                            data-test="upload-isrc"
                        />
                        <flux:error name="isrc" />
                        <flux:description>{{ __('A unique identifier assigned to a track. Use the same ISRC wherever you distribute it.') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('P line') }}</flux:label>
                        <flux:input wire:model="pLine" maxlength="255" data-test="upload-p-line" />
                        <flux:error name="pLine" />
                        <flux:description>{{ __('Identifies the owner of the rights in the original sound recording (the masters).') }}</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Contains music') }}</flux:label>
                        <div class="flex items-center gap-4">
                            <label class="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    wire:model="containsMusic"
                                    value="1"
                                    class="rounded-full border-zinc-300 text-rose-600 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                                    data-test="upload-contains-music-yes"
                                />
                                <span>{{ __('Yes') }}</span>
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    wire:model="containsMusic"
                                    value="0"
                                    class="rounded-full border-zinc-300 text-rose-600 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                                    data-test="upload-contains-music-no"
                                />
                                <span>{{ __('No') }}</span>
                            </label>
                        </div>
                        <flux:error name="containsMusic" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Contains explicit content') }}</flux:label>
                        <label class="flex items-center gap-2 text-sm">
                            <flux:checkbox wire:model="isExplicit" :checked="$isExplicit" data-test="upload-is-explicit" />
                            <span>{{ __('The badge is displayed next to your track title.') }}</span>
                        </label>
                        <flux:error name="isExplicit" />
                    </flux:field>
                </div>
            </flux:card>

            {{-- ------------------------------------------------------------------
                 The preview clip
            ------------------------------------------------------------------ --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Audio clip') }}</flux:heading>
                <flux:subheading>{{ __('Pick the 20 second clip you\'d like to use as your track preview. This will live on your feed and socials.') }}</flux:subheading>

                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>{{ __('Start time') }}</flux:label>
                        <flux:input wire:model="clipStart" placeholder="0:00" data-test="upload-clip-start" />
                        <flux:error name="clipStart" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('End time') }}</flux:label>
                        <flux:input wire:model="clipEnd" placeholder="0:20" data-test="upload-clip-end" />
                        <flux:error name="clipEnd" />
                    </flux:field>
                </div>
            </flux:card>

            {{-- ------------------------------------------------------------------
                 Licensing
            ------------------------------------------------------------------ --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">{{ __('Licensing') }}</flux:heading>
                <flux:subheading>{{ __('Enable Creative Commons licenses options.') }}</flux:subheading>

                <div class="space-y-4">
                    @foreach (\App\Enums\TrackLicense::options() as $license)
                        <label class="flex cursor-pointer items-start gap-3" wire:key="license-{{ $license->value }}">
                            <input
                                type="radio"
                                wire:model="license"
                                value="{{ $license->value }}"
                                class="mt-1 rounded-full border-zinc-300 text-rose-600 focus:ring-rose-500 dark:border-zinc-600 dark:bg-zinc-900"
                                data-test="upload-license-{{ $license->value }}"
                            />
                            <span>
                                <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $license->label() }}</span>
                                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $license->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                <flux:error name="license" />
            </flux:card>

            <div class="flex items-center justify-end gap-3">
                <flux:button icon="x-mark" variant="ghost" :href="route('home')" wire:navigate>{{ __('Cancel') }}</flux:button>
                {{-- The save button waits for the files: saving
                     mid-upload would commit a file that is not
                     there yet. It shows the percent while it
                     waits. --}}
                <flux:button
                    icon="paper-airplane"
                    variant="primary"
                    type="submit"
                    wire:loading.attr="disabled"
                    x-bind:disabled="uploading"
                    data-test="upload-submit"
                >
                    <span wire:loading.remove x-show="! uploading">{{ __('Upload') }}</span>
                    <span wire:loading.remove x-show="uploading" x-text="'{{ __('Uploading…') }} ' + progress + '%'">{{ __('Uploading…') }} 0%</span>
                    <span wire:loading>{{ __('Uploading…') }}</span>
                </flux:button>
            </div>
        </form>
    </div>
</div>
